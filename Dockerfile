# syntax=docker/dockerfile:1
# Satu image berisi nginx + Laravel (repo ini) + API Go (repo backend).

FROM golang:1.25-bookworm AS api
ARG BACKEND_REF=main
ADD https://github.com/ahmadzainulmufid/ordering-soto-backend.git#${BACKEND_REF} /src
WORKDIR /src
RUN CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o /soto-api ./cmd/api

FROM php:8.4-fpm-bookworm
RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql opcache \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize \
    && chown -R www-data:www-data storage bootstrap/cache

COPY --from=api /soto-api /usr/local/bin/soto-api
COPY deploy/nginx.conf /etc/nginx/nginx.conf
COPY deploy/php-fpm.conf /usr/local/etc/php-fpm.d/zz-soto.conf
COPY deploy/entrypoint.sh /usr/local/bin/soto-entrypoint
RUN chmod +x /usr/local/bin/soto-entrypoint

ENV PORT=10000
EXPOSE 10000
CMD ["soto-entrypoint"]
