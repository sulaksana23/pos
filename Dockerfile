FROM php:8.4-fpm-alpine

# System libs + build deps for the PHP extensions Laravel needs on Postgres
RUN apk add --no-cache \
        icu-libs libpq libzip oniguruma \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS icu-dev libpq-dev libzip-dev oniguruma-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql pgsql bcmath intl mbstring opcache pcntl zip \
    && apk del .build-deps

# Composer binary (for artisan/composer commands inside the container)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

# PHP runtime settings for dev containers
RUN { \
        echo 'upload_max_filesize = 32M'; \
        echo 'post_max_size = 32M'; \
        echo 'memory_limit = 256M'; \
        echo 'expose_php = Off'; \
    } > /usr/local/etc/php/conf.d/zz-app.ini

EXPOSE 9000
CMD ["php-fpm"]
