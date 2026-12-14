# syntax=docker/dockerfile:1
#
# One image, several roles (PLAN.md §9, docs/deploy.md):
#   web | horizon | scheduler | reverb | migrate | <any command>
# FrankenPHP serves PHP and the static files in one process (D-067).

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24

FROM node:${NODE_VERSION}-bookworm-slim AS node

# ---------------------------------------------------------------------------
# Base: PHP, its extensions and the tools the backups need.
# ---------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php${PHP_VERSION}-bookworm AS base

RUN install-php-extensions pdo_pgsql redis intl exif zip pcntl gd bcmath

# pg_dump must match the Postgres server (17), Debian ships an older one.
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg \
    && install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && . /etc/os-release \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${VERSION_CODENAME}-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client-17 \
    && rm -rf /var/lib/apt/lists/*

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-votometer.ini"

WORKDIR /app

# ---------------------------------------------------------------------------
# Build: Composer and Node, Vite build (incl. Wayfinder) and the Handbuch.
# ---------------------------------------------------------------------------
FROM base AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan filament:assets \
    && npm run build \
    && npm run handbuch:build \
    && rm -rf node_modules tests handbuch/.vitepress/cache \
    && rm -f public/hot bootstrap/cache/*.php

# ---------------------------------------------------------------------------
# Runtime
# ---------------------------------------------------------------------------
FROM base AS app

ARG VERSION=dev
LABEL org.opencontainers.image.title="Votometer" \
      org.opencontainers.image.version="${VERSION}" \
      org.opencontainers.image.source="https://github.com/timothyoesch/votometer"

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    VOTOMETER_VERSION=${VERSION}

RUN useradd --uid 1000 --create-home --shell /usr/sbin/nologin votometer \
    && mkdir -p /backups \
    && chown -R votometer:votometer /data /config /backups

COPY --from=build --chown=votometer:votometer /app /app
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/votometer

USER votometer

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up > /dev/null || exit 1

ENTRYPOINT ["votometer"]
CMD ["web"]
