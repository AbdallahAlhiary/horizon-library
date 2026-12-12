#!/bin/sh
# Container start: cache configuration, apply migrations, then serve.
set -eu

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec frankenphp php-server --listen ":${PORT}" --root public/
