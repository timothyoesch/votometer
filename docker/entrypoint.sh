#!/bin/sh
# Roles of the one Votometer image (docs/deploy.md). Anything else is run as is,
# e.g. `docker compose run --rm web php artisan votometer:user:create`.
set -e

cd /app

optimize() {
    php artisan optimize --no-interaction > /dev/null
}

case "${1:-web}" in
    web)
        optimize
        exec frankenphp run --config /etc/frankenphp/Caddyfile
        ;;
    horizon)
        optimize
        exec php artisan horizon
        ;;
    scheduler)
        optimize
        exec php artisan schedule:work
        ;;
    reverb)
        optimize
        exec php artisan reverb:start --host=0.0.0.0 --port=8080
        ;;
    migrate)
        exec php artisan migrate --force --no-interaction
        ;;
    *)
        exec "$@"
        ;;
esac
