ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli-alpine

# pdo_sqlite is built in; pdo_mysql and pdo_pgsql run the storage contract
# tests against the mysql and postgres services; gd draws the image CAPTCHA
# and, with JPEG as in CI, sends the slider CAPTCHA's photos as JPEG.
RUN apk add --no-cache rsync git unzip libpq libpng libjpeg-turbo \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers postgresql-dev libpng-dev libjpeg-turbo-dev zlib-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install pdo_mysql pdo_pgsql gd \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# Composer 2.9+ refuses every Laravel 12 release because of malformed
# advisory ranges on Packagist; the Laravel 12 services install with 2.8.
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer-2.8
COPY docker/php/run.sh /usr/local/bin/run

ENV COMPOSER_HOME=/composer \
    COMPOSER_ROOT_VERSION=3.x-dev
WORKDIR /work
ENTRYPOINT ["run"]
CMD ["composer", "test"]
