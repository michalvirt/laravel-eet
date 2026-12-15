#!/bin/sh
set -eu

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan config:cache
    php artisan migrate --force --isolated
fi

exec "$@"
