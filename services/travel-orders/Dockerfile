# syntax=docker/dockerfile:1

FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache icu-libs libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip opcache pcntl bcmath sockets \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

FROM base AS dev

COPY docker/php/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini
COPY docker/php/entrypoint-dev.sh /usr/local/bin/entrypoint-dev

ENTRYPOINT ["entrypoint-dev"]
CMD ["php-fpm"]
