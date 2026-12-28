#!/bin/sh
# Obnova ze zálohy: scripts/restore.sh db-*.sql.gz [storage-*.tar.gz]
# Nejdřív zastavte app, worker a scheduler; mariadb musí běžet. Potřebujete původní APP_KEY.
set -eu

DB=${1:?cesta k db-*.sql.gz}
FILES=${2:-}

# Both archives are checked before anything is overwritten.
gzip -t "$DB"
if [ -n "$FILES" ]; then
    tar -tzf "$FILES" > /dev/null
fi

gunzip -c "$DB" | docker compose exec -T mariadb sh -c 'exec mariadb --user="$MARIADB_USER" --password="$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
echo "Databáze obnovena."

if [ -n "$FILES" ]; then
    # A throwaway container with the storage volume, so the application can stay stopped.
    docker compose run --rm -T --no-deps app tar -xzf - -C /var/www/html/storage < "$FILES"
    echo "Soubory obnoveny."
fi

echo "Spusťte docker compose up -d, potom php artisan ops:watchdog a eet:canary a otevřete jeden doklad."
