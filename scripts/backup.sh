#!/bin/sh
# Záloha databáze a souborů aplikace (bez cache PDF). APP_KEY uložte zvlášť.
# Spouštějte z adresáře nasazení, kontejnery musí běžet.
# Kopie mimo server: nastavte BACKUP_REMOTE (cíl rsync).
set -eu

STAMP=$(date -u +%Y%m%dT%H%M%SZ)
OUT=${BACKUP_DIR:-./backups}
DB="$OUT/db-$STAMP.sql"
FILES="$OUT/storage-$STAMP.tar.gz"

umask 077
mkdir -p "$OUT"
# A failed run leaves no partial archive that could pass for a backup.
trap 'rm -f "$DB" "$FILES.part"' EXIT

# Credentials are read inside the database container, not on the host.
docker compose exec -T mariadb sh -c 'exec mariadb-dump --single-transaction --user="$MARIADB_USER" --password="$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > "$DB"
test -s "$DB"
gzip "$DB"

docker compose exec -T app tar -czf - -C /var/www/html/storage --exclude=app/private/cache app > "$FILES.part"
test -s "$FILES.part"
mv "$FILES.part" "$FILES"

if [ -n "${BACKUP_REMOTE:-}" ]; then
    rsync -a "$OUT/" "$BACKUP_REMOTE/"
fi

echo "Záloha $STAMP je v $OUT: $(basename "$DB").gz a $(basename "$FILES")."
echo "Ověřte obnovu skriptem scripts/restore.sh a zkontrolujte, že máte uložený APP_KEY."
