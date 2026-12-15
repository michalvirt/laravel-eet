#!/bin/sh
# Noční záloha MariaDB a privátního úložiště. PDF cache se nezálohuje.
# Kopie mimo hostitele: nastavte BACKUP_REMOTE (rsync cíl).
set -eu

STAMP=$(date -u +%Y%m%dT%H%M%SZ)
OUT=${BACKUP_DIR:-./backups}
mkdir -p "$OUT"
docker compose exec -T mariadb mariadb-dump --single-transaction --user="${DB_USERNAME:-pokladna}" --password="${DB_PASSWORD:-pokladna}" "${DB_DATABASE:-pokladna}" | gzip > "$OUT/db-$STAMP.sql.gz"

if [ -n "${BACKUP_REMOTE:-}" ]; then
    rsync -a "$OUT/" "$BACKUP_REMOTE/"
fi

echo "Záloha $STAMP je v $OUT. Ověřte obnovu skriptem scripts/restore.sh."
