# syntax=docker/dockerfile:1

FROM composer:2 AS vendor
WORKDIR /app

COPY composer.json composer.lock* ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress

COPY . .
RUN composer dump-autoload --optimize


FROM php:8.4-apache
WORKDIR /var/www/html

RUN apt-get update; \
    apt-get install -y --no-install-recommends unzip libonig-dev; \
    docker-php-ext-install pdo_mysql mbstring; \
    a2enmod headers; \
    rm -rf /var/lib/apt/lists/*

# PHP settings (upload limits, memory)
RUN { \
      echo 'upload_max_filesize=10M'; \
      echo 'post_max_size=12M'; \
      echo 'memory_limit=256M'; \
    } > /usr/local/etc/php/conf.d/app.ini

COPY --from=vendor /app/vendor /var/www/html/vendor
COPY composer.json /var/www/html/composer.json
COPY app.php /var/www/html/app.php
COPY index.php /var/www/html/index.php
COPY reports.php /var/www/html/reports.php
COPY schedules.php /var/www/html/schedules.php
COPY workers.php /var/www/html/workers.php

RUN chown -R www-data:www-data /var/www/html
