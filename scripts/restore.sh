#!/bin/sh
# Obnova ze zálohy. Před ostrým během ověřte, že APP_KEY leží mimo tuto zálohu
# a že se po obnově otevře jeden EET certifikát.
set -eu

FILE=${1:?cesta k db-*.sql.gz}
gunzip -c "$FILE" | docker compose exec -T mariadb mariadb --user="${DB_USERNAME:-pokladna}" --password="${DB_PASSWORD:-pokladna}" "${DB_DATABASE:-pokladna}"
echo "Databáze obnovena. Spusťte php artisan ops:watchdog a otevřete jeden doklad."
