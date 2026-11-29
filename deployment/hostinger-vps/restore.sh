#!/usr/bin/env bash
set -euo pipefail

# Restore backup. DANGEROUS if pointed at production.
# Requires explicit confirmation flag.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

BACKUP_DIR=""
CONFIRM=""

usage() {
  cat <<EOF
Usage: $0 --backup-dir <path> --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES
Restores MySQL dump and storage volumes from a backup directory created by backup.sh.
Test on an isolated environment first.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --backup-dir) BACKUP_DIR="${2:-}"; shift 2 ;;
    --confirm) CONFIRM="${2:-}"; shift 2 ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Unknown arg: $1" >&2; usage; exit 1 ;;
  esac
done

[ -n "$BACKUP_DIR" ] || { echo "[RESTORE FAIL] --backup-dir required" >&2; exit 1; }
[ "$CONFIRM" = "OVERWRITE_TARGET_DATABASE_AND_VOLUMES" ] || { echo "[RESTORE FAIL] explicit --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES required" >&2; exit 1; }
[ -d "$BACKUP_DIR" ] || { echo "[RESTORE FAIL] backup dir not found" >&2; exit 1; }
[ -s "$BACKUP_DIR/db.sql.gz" ] || { echo "[RESTORE FAIL] db.sql.gz missing/empty" >&2; exit 1; }
[ -f .env ] || { echo "[RESTORE FAIL] .env missing" >&2; exit 1; }

DB_NAME=$(grep '^DB_DATABASE=' .env | tail -n1 | cut -d= -f2-)
DB_USER=$(grep '^DB_USERNAME=' .env | tail -n1 | cut -d= -f2-)
DB_PASS=$(grep '^DB_PASSWORD=' .env | tail -n1 | cut -d= -f2-)
DB_NAME=${DB_NAME:-taisartownhub}
DB_USER=${DB_USER:-taisar}

resolve_volume() {
  local key="$1"
  docker compose config --format json 2>/dev/null | python -c "import json,sys; c=json.load(sys.stdin); print(c.get('volumes',{}).get('$key',{}).get('name','$key'))" 2>/dev/null \
    || docker volume ls -q | grep "_${key}$" | head -n1 \
    || echo "$key"
}

echo "[RESTORE] Restoring DB $DB_NAME from $BACKUP_DIR/db.sql.gz"
gunzip -c "$BACKUP_DIR/db.sql.gz" | docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql mysql -u "$DB_USER" "$DB_NAME"

if [ -f "$BACKUP_DIR/private_vault.tar.gz" ]; then
  VAULT_VOL=$(resolve_volume private_vault)
  echo "[RESTORE] Restoring private vault volume $VAULT_VOL"
  docker run --rm -v "$VAULT_VOL:/data" -v "$BACKUP_DIR:/backup:ro" alpine sh -c "rm -rf /data/* /data/.[!.]* /data/..?* 2>/dev/null || true; tar -xzf /backup/private_vault.tar.gz -C /data"
fi

if [ -f "$BACKUP_DIR/public_storage.tar.gz" ]; then
  PUBLIC_VOL=$(resolve_volume public_storage)
  echo "[RESTORE] Restoring public storage volume $PUBLIC_VOL"
  docker run --rm -v "$PUBLIC_VOL:/data" -v "$BACKUP_DIR:/backup:ro" alpine sh -c "rm -rf /data/* /data/.[!.]* /data/..?* 2>/dev/null || true; tar -xzf /backup/public_storage.tar.gz -C /data"
fi

echo "[RESTORE] Complete. Verify application health and data integrity."