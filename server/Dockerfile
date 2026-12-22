# Laravel API (PHP-FPM). Dipakai service api dan scheduler di compose.yaml.
FROM php:8.4-fpm-alpine AS base
RUN docker-php-ext-install opcache \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-honeycake.ini"
COPY docker/fpm.conf /usr/local/etc/php-fpm.d/zzz-honeycake.conf
WORKDIR /app

FROM base AS build
RUN apk add --no-cache unzip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction

FROM base
COPY --from=build /app /app
RUN chown -R www-data:www-data storage bootstrap/cache
USER www-data
# Config di-cache saat start karena nilainya berasal dari environment container.
CMD ["sh", "-c", "php artisan config:cache && exec php-fpm"]
