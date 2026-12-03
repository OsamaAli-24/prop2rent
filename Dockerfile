FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit
COPY . .
RUN npm run build

FROM php:8.4-apache-bookworm
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libpng-dev libzip-dev unzip \
    && docker-php-ext-install bcmath gd intl pcntl pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/prop2rent
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY . .
COPY --from=assets /app/public/build ./public/build
COPY deploy/prop2rent-apache.conf /etc/apache2/sites-available/000-default.conf
RUN mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --classmap-authoritative \
    && chown -R www-data:www-data storage bootstrap/cache
