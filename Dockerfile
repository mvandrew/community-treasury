# syntax=docker/dockerfile:1
FROM php:8.5-apache-bookworm AS base
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite \
    && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's|:80>|:8080>|;s|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n</Directory>\n' > /etc/apache2/conf-enabled/treasury.conf \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && mkdir -p /var/run/apache2 /var/lock/apache2 \
    && chown www-data:www-data /var/run/apache2 /var/lock/apache2
WORKDIR /var/www/html

FROM node:24-bookworm-slim AS node
FROM base AS tools
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/ /usr/local/
RUN apt-get update && apt-get install -y --no-install-recommends git unzip make \
    && rm -rf /var/lib/apt/lists/*
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && composer dump-autoload --no-dev --optimize --no-interaction

FROM tools AS assets
RUN make SAIL=env build

FROM assets AS checks
RUN touch .env && composer install --prefer-dist --no-interaction --no-progress \
    && php artisan wayfinder:generate --with-form

FROM base AS production
COPY --from=assets /var/www/html/vendor vendor/
COPY --from=assets /var/www/html/public public/
COPY app app/
COPY bootstrap/*.php bootstrap/
COPY config config/
COPY database/migrations database/migrations/
COPY database/seeders database/seeders/
COPY lang lang/
COPY resources/views resources/views/
COPY routes routes/
COPY artisan composer.json ./
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views \
        storage/logs storage/app/private storage/app/public \
    && php artisan package:discover --no-ansi \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 8080
