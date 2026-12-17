# syntax=docker/dockerfile:1
#
# One image, several roles (PLAN.md §9, docs/deploy.md). The role is the command:
# FrankenPHP by default, `php artisan horizon` and so on for the others.
# Based on serversideup/php (D-081): its entrypoint runs `artisan optimize`, and
# the migrations where AUTORUN_LARAVEL_MIGRATION=true (only in "web").

ARG PHP_VERSION=8.4
ARG SERVERSIDEUP_VERSION=v5.2.8
ARG NODE_VERSION=24

FROM node:${NODE_VERSION}-bookworm-slim AS node

# ---------------------------------------------------------------------------
# Base: PHP, its extensions and the tools the backups need.
# ---------------------------------------------------------------------------
FROM serversideup/php:${PHP_VERSION}-frankenphp-trixie-${SERVERSIDEUP_VERSION} AS base

USER root

# On top of the image's own: mbstring opcache pcntl pdo_pgsql redis zip …
RUN install-php-extensions intl exif gd bcmath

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

# ---------------------------------------------------------------------------
# Build: Composer packages, Vite build (incl. Wayfinder) and the Handbuch.
# ---------------------------------------------------------------------------
FROM base AS build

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
    && rm -rf node_modules tests handbuch scripts docs \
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
    VOTOMETER_VERSION=${VERSION} \
    SHOW_WELCOME_MESSAGE=false \
    HEALTHCHECK_PATH=/up \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=false \
    AUTORUN_LARAVEL_STORAGE_LINK=false \
    PHP_OPCACHE_ENABLE=1 \
    PHP_OPCACHE_ENABLE_CLI=0 \
    PHP_UPLOAD_MAX_FILE_SIZE=25M \
    PHP_POST_MAX_SIZE=30M

# uid 1000 as in v0.1.0, so existing volumes stay writable.
RUN docker-php-serversideup-set-id www-data 1000:1000 \
    && mkdir -p /backups \
    && docker-php-serversideup-set-file-permissions --owner www-data:www-data --service frankenphp --dir /backups

COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html
COPY docker/Caddyfile /etc/frankenphp/Caddyfile

USER www-data
