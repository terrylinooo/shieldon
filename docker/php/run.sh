#!/bin/sh
# Copy the read-only source into this container's own work dir, install the
# dependencies for the requested Laravel version, then run the command.
# Each service keeps its own vendor/ volume, so the matrix can run in parallel
# without touching the host's vendor/ or composer.lock.
set -eu

: "${LARAVEL_VERSION:?LARAVEL_VERSION is required}"

rsync -a --delete \
    --exclude /vendor --exclude /composer.lock --exclude /.git \
    --exclude /assets/node_modules --exclude /.phpunit.cache \
    /src/ /work/

composer require --dev --no-update --no-interaction "laravel/framework:^${LARAVEL_VERSION}.0"
composer update --prefer-dist --no-interaction --no-progress

exec "$@"
