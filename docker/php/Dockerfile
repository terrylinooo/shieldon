ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli-alpine

RUN apk add --no-cache rsync git unzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers \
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
