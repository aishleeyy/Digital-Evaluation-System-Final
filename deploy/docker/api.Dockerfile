FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl opcache pdo_mysql zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/api
COPY des-api/ .
RUN composer install \
        --no-dev \
        --prefer-dist \
        --no-interaction \
        --no-progress \
        --optimize-autoloader \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs public/booths \
    && chown -R www-data:www-data storage bootstrap/cache public/booths

ENV PHP_FPM_MAX_CHILDREN=48
COPY deploy/docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-rstw-pool.conf

COPY deploy/docker/php-opcache.ini /usr/local/etc/php/conf.d/zz-rstw-opcache.ini
COPY deploy/docker/api-entrypoint.sh /usr/local/bin/rstw-api-entrypoint
RUN chmod +x /usr/local/bin/rstw-api-entrypoint

ENTRYPOINT ["rstw-api-entrypoint"]
CMD ["php-fpm", "-F"]
