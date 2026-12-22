# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# PDPRETS — production image
# Laravel 13 (PHP 8.5) + Inertia/React frontend served by Apache.
# Two stages: Node builds the Vite bundle, PHP serves the application.
# ---------------------------------------------------------------------------

# ---- Stage 1: frontend assets ---------------------------------------------
FROM node:22-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.ts tsconfig.json ./
COPY resources ./resources
COPY public ./public

RUN npm run build


# ---- Stage 2: application runtime -----------------------------------------
FROM php:8.5-apache

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

# Runtime libraries + PHP extensions the application actually requires
# (composer.lock requires ext-json/ctype/filter/hash/mbstring/openssl/session/
# tokenizer/fileinfo/curl/iconv/dom/libxml/pcre/xml/phar/xmlwriter; the
# database driver is pgsql, and zip/intl/bcmath/gd cover storage and formatting).
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libzip-dev \
        libicu-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        unzip \
        git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        zip \
        intl \
        bcmath \
        gd \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dependency layer first so application edits do not reinstall packages.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# Application source
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN rm -f bootstrap/cache/*.php \
    && composer dump-autoload --optimize --no-dev --no-scripts \
    && php artisan package:discover --ansi

# Apache: serve from public/, allow the Laravel front controller, keep the
# security headers in public/.htaccess effective.
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php-production.ini /usr/local/etc/php/conf.d/99-production.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public/build \
    && chmod -R ug+rwX storage bootstrap/cache

# Hugging Face Spaces run containers as UID 1000 and expect the app on 7860.
# Bake both in so the entrypoint never needs root to rewrite Apache config.
RUN useradd --create-home -u 1000 user \
    && sed -ri "s/^Listen .*/Listen 7860/" /etc/apache2/ports.conf \
    && sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:7860>/" /etc/apache2/sites-available/000-default.conf \
    && echo 'export APACHE_RUN_USER=user' >> /etc/apache2/envvars \
    && echo 'export APACHE_RUN_GROUP=user' >> /etc/apache2/envvars \
    && chown -R user:user /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public/build \
    && chmod -R ug+rwX /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 7860

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["apache2-foreground"]
