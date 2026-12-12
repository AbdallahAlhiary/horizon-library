#!/bin/sh
# Container start-up. Order matters:
#   1. check the settings, and stop with a clear message if anything is wrong;
#   2. apply migrations as the schema owner (never "fresh", never seeding);
#   3. in demo mode only, seed an empty database or reset a stale demo one;
#   4. cache configuration for the app role and serve.
# Nothing here can wipe a database that the demo seeder did not create.
set -eu

php artisan app:preflight

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --database=pgsql_migrations --force --no-interaction
fi

php artisan demo:prepare --no-interaction

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# exec, so FrankenPHP receives the platform's SIGTERM and drains requests.
exec frankenphp php-server --listen ":${PORT}" --root public/
