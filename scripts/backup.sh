#!/usr/bin/env sh
set -eu

BACKUP_DIR="${1:-./backups}"
mkdir -p "$BACKUP_DIR"

TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
OUT_FILE="${BACKUP_DIR}/equipment_db_${TIMESTAMP}.sql.gz"

echo "Creating compressed MySQL backup at ${OUT_FILE}..."
docker compose exec -T mysql mysqldump \
  --single-transaction \
  --routines \
  --triggers \
  --no-tablespaces \
  -u equipment \
  -pequipment_secret \
  equipment_db | gzip > "$OUT_FILE"

if command -v sha256sum >/dev/null 2>&1; then
  sha256sum "$OUT_FILE" > "${OUT_FILE}.sha256"
fi

echo "Backup complete: ${OUT_FILE}"
