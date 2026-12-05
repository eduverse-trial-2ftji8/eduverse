# syntax=docker/dockerfile:1
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs

FROM php:8.4-fpm-alpine AS app
RUN apk add --no-cache supervisor postgresql-dev libzip-dev icu-dev oniguruma-dev $PHPIZE_DEPS \
 && docker-php-ext-install pdo_pgsql pgsql zip intl bcmath opcache \
 && pecl install redis && docker-php-ext-enable redis \
 && apk del $PHPIZE_DEPS \
 && addgroup -g 1000 laravel && adduser -G laravel -u 1000 -D laravel

WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY --chown=laravel:laravel . .
RUN composer dump-autoload --optimize --no-dev \
 && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
 && chown -R laravel:laravel storage bootstrap/cache

USER laravel
EXPOSE 9000
CMD ["php-fpm"]
