# syntax=docker/dockerfile:1
FROM php:8.3-apache-bookworm AS phpbase
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev unzip git apache2-utils \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 pdo_pgsql intl zip gd bcmath opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html

FROM phpbase AS backend
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY --from=backend /var/www/html .
RUN npm ci && npm run build && rm -rf node_modules

FROM phpbase AS runtime
WORKDIR /var/www/html
COPY --from=assets /app .
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/start.sh /usr/local/bin/shmri-start
RUN sed -i 's/^Listen 80$/Listen 10000/' /etc/apache2/ports.conf \
    && printf '<IfModule mpm_prefork_module>\nStartServers 1\nMinSpareServers 1\nMaxSpareServers 2\nMaxRequestWorkers 4\nMaxConnectionsPerChild 500\n</IfModule>\n' > /etc/apache2/mods-available/mpm_prefork.conf \
    && chmod +x /usr/local/bin/shmri-start \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && printf 'opcache.enable=1\nopcache.validate_timestamps=0\nmemory_limit=192M\n' > /usr/local/etc/php/conf.d/shmri.ini
EXPOSE 10000
CMD ["/usr/local/bin/shmri-start"]
