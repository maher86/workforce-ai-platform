# syntax=docker/dockerfile:1
FROM composer:2 AS composer
FROM node:22-bookworm-slim AS node
FROM php:8.4-fpm-bookworm AS build
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev libicu-dev ffmpeg \
    && docker-php-ext-install -j2 pdo_pgsql intl zip bcmath pcntl opcache \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
WORKDIR /var/www/html
ENV COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=testing CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
COPY apps/platform/ ./
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private/reports \
    && composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader \
    && npm ci && npm run build \
    && rm -rf node_modules bootstrap/cache/*.php
FROM php:8.4-fpm-bookworm AS app
RUN apt-get update && apt-get install -y --no-install-recommends libpq5 libzip4 libicu72 ffmpeg \
    && rm -rf /var/lib/apt/lists/*
COPY --from=build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=build /usr/local/etc/php/conf.d/docker-php-ext-*.ini /usr/local/etc/php/conf.d/
WORKDIR /var/www/html
COPY --from=build --chown=www-data:www-data /var/www/html/ ./
COPY infra/deploy/php.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY infra/deploy/entrypoint.sh /usr/local/bin/workforce-entrypoint
RUN chmod 755 /usr/local/bin/workforce-entrypoint
ARG SOURCE_REVISION
LABEL org.opencontainers.image.revision=$SOURCE_REVISION
USER www-data
EXPOSE 9000
ENTRYPOINT ["workforce-entrypoint"]
CMD ["php-fpm", "-F"]
FROM nginx:stable-alpine AS web
COPY infra/deploy/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /var/www/html/public/ /var/www/html/public/
ARG SOURCE_REVISION
LABEL org.opencontainers.image.revision=$SOURCE_REVISION
EXPOSE 8080
