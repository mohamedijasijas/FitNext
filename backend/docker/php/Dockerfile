FROM php:8.2-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libonig-dev libicu-dev libxml2-dev libsqlite3-dev \
    && docker-php-ext-install -j$(nproc) pdo_mysql pdo_sqlite mbstring intl zip bcmath pcntl dom xml \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/development.ini /usr/local/etc/php/conf.d/fitnext.ini
WORKDIR /var/www/html
EXPOSE 8000

# Development image. Source and vendor are mounted by Compose.
# Production deployment will use a separate immutable PHP-FPM/Nginx image.
