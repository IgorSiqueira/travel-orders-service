# syntax=docker/dockerfile:1

FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache icu-libs libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip opcache pcntl bcmath sockets \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Desenvolvimento: o código vem montado do host e o entrypoint instala as dependências.
FROM base AS dev

COPY docker/php/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini
COPY docker/php/entrypoint-dev.sh /usr/local/bin/entrypoint-dev

ENTRYPOINT ["entrypoint-dev"]
CMD ["php-fpm"]

# Dependências de produção, numa etapa à parte para o cache das camadas só cair quando o composer.lock mudar.
FROM base AS vendor

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

# Produção (docker-compose.prod.yml): o código vai dentro da imagem, sem pacotes de desenvolvimento,
# com o opcache sem revalidar arquivos. Serve à API (php-fpm) e ao relay do outbox.
FROM base AS prod

COPY docker/php/prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY --chmod=755 docker/php/entrypoint-prod.sh /usr/local/bin/entrypoint-prod
COPY --from=vendor /var/www/html/vendor ./vendor
COPY . .

# O dump roda o package:discover, que grava em bootstrap/cache; o entrypoint grava ali o cache de
# configuração e de rotas, já como www-data.
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENTRYPOINT ["entrypoint-prod"]
CMD ["php-fpm"]

# Produção: o nginx da API, com os arquivos públicos dentro da imagem (nada montado do host).
FROM nginx:1.27-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
