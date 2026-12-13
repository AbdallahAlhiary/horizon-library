# syntax=docker/dockerfile:1

# One container: FrankenPHP serves the Laravel app (PHP 8.4) and its built assets.

FROM dunglas/frankenphp:1-php8.4-bookworm AS base
RUN install-php-extensions pdo_pgsql pcntl intl zip opcache
# The image gives the binary a file capability to bind ports below 1024. This
# app listens on $PORT (8080 or the host's choice), and hosts that drop all
# capabilities refuse to run a binary that carries one ("Operation not
# permitted"), so remove it.
RUN setcap -r /usr/local/bin/frankenphp
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-horizon.ini"

# --- build: PHP dependencies and the Vite bundle --------------------------------
FROM base AS build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
# The Wayfinder Vite plugin reads the route list, so the app must boot during the
# build; the autoloader has to exist before artisan runs.
RUN composer dump-autoload --optimize \
    && cp .env.example .env && php artisan key:generate \
    && npm run build \
    && rm -rf node_modules .env \
    && composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --no-progress \
    && rm -rf tests storage/logs/* bootstrap/cache/*.php

# --- runtime ---------------------------------------------------------------------
FROM base AS runtime
WORKDIR /app
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PORT=8080
COPY --from=build --chown=www-data:www-data /app /app
RUN chmod +x docker/start.sh \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data /data /config storage bootstrap/cache
USER www-data
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s CMD php -r 'exit(@file_get_contents("http://127.0.0.1:".getenv("PORT")."/up") === false ? 1 : 0);'
CMD ["docker/start.sh"]
