#!/bin/sh
set -eu

php artisan config:cache

# The application container migrates the database before it starts serving.
# A failure ends the start and the restart policy tries again.
if [ "${1:-}" = "supervisord" ]; then
    runuser -u www-data -- php artisan migrate --force
    runuser -u www-data -- php artisan app:assert-no-dev-accounts
fi

exec "$@"
