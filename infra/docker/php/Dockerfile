# Local-development image.
FROM php:8.4-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
       git unzip libicu-dev libonig-dev libpq-dev libsqlite3-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" \
       bcmath intl mbstring opcache pcntl pdo_pgsql pdo_sqlite zip \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

COPY dev-opcache.ini /usr/local/etc/php/conf.d/99-dev-opcache.ini

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

EXPOSE 9000

CMD ["php-fpm"]
