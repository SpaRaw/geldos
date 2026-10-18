# Dev/CI image: PHP 8.5 CLI + Composer + extensions needed by Laravel, GD image resize, pcov coverage.
FROM php:8.5-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl gd zip bcmath pcntl exif \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN { \
        echo 'memory_limit=2G'; \
        echo 'pcov.enabled=1'; \
        echo 'pcov.directory=/app/backend/app'; \
        echo 'error_reporting=E_ALL'; \
        echo 'display_errors=On'; \
    } > /usr/local/etc/php/conf.d/zz-geldos.ini

ENV COMPOSER_HOME=/tmp/composer COMPOSER_CACHE_DIR=/tmp/composer-cache
WORKDIR /app
