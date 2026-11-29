#!/usr/bin/env bash
set -euo pipefail

# Backup MySQL + private vault + public storage. No secrets printed.
# Default backup location is OUTSIDE the git checkout.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

DEFAULT_BACKUP_ROOT="/var/backups/taisartownhub"
BACKUP_ROOT="${BACKUP_ROOT:-$DEFAULT_BACKUP_ROOT}"
TS="$(date -u +%Y%m%dT%H%M%SZ)"
OUT="$BACKUP_ROOT/$TS"

fail() { echo "[BACKUP FAIL] $*" >&2; exit 1; }
ok() { echo "[BACKUP OK] $*"; }

[ -f .env ] || fail ".env missing"

# Refuse to place backups inside the git checkout by default.
case "$BACKUP_ROOT" in
  "$ROOT_DIR"/*) fail "BACKUP_ROOT must be outside git checkout (got inside $ROOT_DIR). Set BACKUP_ROOT to a protected external path." ;;
esac

mkdir -p "$OUT"
chmod 700 "$BACKUP_ROOT" "$OUT" 2>/dev/null || true

# Read DB vars from .env without exporting to shell history/logs
DB_NAME=$(grep '^DB_DATABASE=' .env | tail -n1 | cut -d= -f2- | tr -d '\r')
DB_USER=$(grep '^DB_USERNAME=' .env | tail -n1 | cut -d= -f2- | tr -d '\r')
DB_PASS=$(grep '^DB_PASSWORD=' .env | tail -n1 | cut -d= -f2- | tr -d '\r')
DB_NAME=${DB_NAME:-taisartownhub}
DB_USER=${DB_USER:-taisar}

echo "[BACKUP] Creating MySQL dump"
docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql \
  mysqldump --single-transaction --routines --triggers --databases "$DB_NAME" -u "$DB_USER" | gzip > "$OUT/db.sql.gz"

[ -s "$OUT/db.sql.gz" ] || fail "DB dump empty"
gzip -t "$OUT/db.sql.gz" || fail "DB dump gzip integrity check failed"
ok "DB dump created and verified"

# Detect initial install / no previous application data
TABLE_COUNT=$(docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql \
  mysql -N -B -u "$DB_USER" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${DB_NAME}' AND table_name NOT LIKE 'phpmyadmin%';" 2>/dev/null | tr -d '\r' || echo "unknown")
INITIAL_INSTALL="false"
if [ "$TABLE_COUNT" = "0" ]; then
  INITIAL_INSTALL="true"
  ok "No previous application tables detected; recording initial-install backup"
fi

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
gzip -t "$OUT/private_vault.tar.gz" || fail "private_vault archive integrity check failed"

echo "[BACKUP] Archiving public storage volume ($PUBLIC_VOL)"
docker run --rm -v "$PUBLIC_VOL:/data:ro" -v "$OUT":/backup alpine \
  tar -czf /backup/public_storage.tar.gz -C /data .
gzip -t "$OUT/public_storage.tar.gz" || fail "public_storage archive integrity check failed"

echo "[BACKUP] Recording metadata"
{
  echo "timestamp_utc=$TS"
  echo "git_sha=$(git rev-parse HEAD 2>/dev/null || echo unknown)"
  echo "db_name=$DB_NAME"
  echo "table_count=$TABLE_COUNT"
  echo "initial_install=$INITIAL_INSTALL"
  echo "backup_root=$BACKUP_ROOT"
} > "$OUT/metadata.txt"
chmod 600 "$OUT/metadata.txt" 2>/dev/null || true

# Retention: do NOT auto-delete unless explicitly configured.
if [ -n "${BACKUP_RETENTION_DAYS:-}" ]; then
  echo "[BACKUP] Applying retention: ${BACKUP_RETENTION_DAYS} days"
  find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -mtime +"$BACKUP_RETENTION_DAYS" -print -exec rm -rf {} \;
fi

echo "[BACKUP] Complete: $OUT"