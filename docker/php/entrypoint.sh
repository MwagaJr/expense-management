#!/bin/sh
set -e
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force
  php artisan db:seed --force
fi
if [ "${APP_ENV:-}" = "production" ]; then
  php artisan config:cache
  php artisan route:cache
fi
exec docker-php-entrypoint "$@"
