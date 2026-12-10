#!/bin/sh
# Copy the read-only source into this container's own work dir, install the
# dependencies for the requested Laravel version, then run the command.
# Each service keeps its own vendor/ volume, so the matrix can run in parallel
# without touching the host's vendor/ or composer.lock.
set -eu

: "${LARAVEL_VERSION:?LARAVEL_VERSION is required}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"

rsync -a --delete \
    --exclude /vendor --exclude /composer.lock --exclude /.git \
    --exclude /assets/node_modules --exclude /resources/panel/node_modules \
    --exclude /.phpunit.cache \
    /src/ /work/

"$COMPOSER_BIN" require --dev --no-update --no-interaction "laravel/framework:^${LARAVEL_VERSION}.0"
"$COMPOSER_BIN" update --prefer-dist --no-interaction --no-progress

exec "$@"
