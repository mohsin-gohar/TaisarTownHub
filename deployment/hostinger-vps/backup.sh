#!/usr/bin/env bash
set -euo pipefail

# Backup MySQL + private vault + public storage. No secrets printed.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

BACKUP_ROOT="${BACKUP_ROOT:-$ROOT_DIR/.backups}"
TS="$(date -u +%Y%m%dT%H%M%SZ)"
OUT="$BACKUP_ROOT/$TS"
mkdir -p "$OUT"
chmod 700 "$BACKUP_ROOT" "$OUT"

[ -f .env ] || { echo "[BACKUP FAIL] .env missing" >&2; exit 1; }

# Read DB vars from .env without exporting to shell history/logs
DB_NAME=$(grep '^DB_DATABASE=' .env | tail -n1 | cut -d= -f2-)
DB_USER=$(grep '^DB_USERNAME=' .env | tail -n1 | cut -d= -f2-)
DB_PASS=$(grep '^DB_PASSWORD=' .env | tail -n1 | cut -d= -f2-)
DB_NAME=${DB_NAME:-taisartownhub}
DB_USER=${DB_USER:-taisar}

echo "[BACKUP] Creating MySQL dump"
docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql \
  mysqldump --single-transaction --routines --triggers -u "$DB_USER" "$DB_NAME" | gzip > "$OUT/db.sql.gz"

[ -s "$OUT/db.sql.gz" ] || { echo "[BACKUP FAIL] DB dump empty" >&2; exit 1; }

resolve_volume() {
  local key="$1"
  docker compose config --format json 2>/dev/null | python -c "import json,sys; c=json.load(sys.stdin); print(c.get('volumes',{}).get('$key',{}).get('name','$key'))" 2>/dev/null \
    || docker volume ls -q | grep "_${key}$" | head -n1 \
    || echo "$key"
}

VAULT_VOL=$(resolve_volume private_vault)
PUBLIC_VOL=$(resolve_volume public_storage)

echo "[BACKUP] Archiving private vault volume ($VAULT_VOL)"
docker run --rm -v "$VAULT_VOL:/data:ro" -v "$OUT":/backup alpine \
  tar -czf /backup/private_vault.tar.gz -C /data .

echo "[BACKUP] Archiving public storage volume ($PUBLIC_VOL)"
docker run --rm -v "$PUBLIC_VOL:/data:ro" -v "$OUT":/backup alpine \
  tar -czf /backup/public_storage.tar.gz -C /data .

echo "[BACKUP] Recording metadata"
{
  echo "timestamp_utc=$TS"
  echo "git_sha=$(git rev-parse HEAD 2>/dev/null || echo unknown)"
  echo "db_name=$DB_NAME"
} > "$OUT/metadata.txt"

echo "[BACKUP] Complete: $OUT"