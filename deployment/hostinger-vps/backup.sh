#!/usr/bin/env bash
set -euo pipefail

# Backup MySQL + private vault + public storage. No secrets printed.
# Default backup location is OUTSIDE the git checkout.
# Any failure to secure permissions or verify integrity aborts the backup:
# it must never report success when the archive is unreadable or unprotected.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

DEFAULT_BACKUP_ROOT="/var/backups/taisartownhub"
BACKUP_ROOT="${BACKUP_ROOT:-$DEFAULT_BACKUP_ROOT}"
TS="$(date -u +%Y%m%dT%H%M%SZ)"
OUT="$BACKUP_ROOT/$TS"

fail() { echo "[BACKUP FAIL] $*" >&2; exit 1; }
ok() { echo "[BACKUP OK] $*"; }

[ -f .env ] || fail ".env missing"

# Refuse to place backups inside the git checkout. Resolve the FINAL path
# (including a symlinked BACKUP_ROOT) before writing any dump or archive.
ROOT_REAL="$(cd "$ROOT_DIR" && pwd -P)"
umask 077
mkdir -p "$BACKUP_ROOT" || fail "cannot create backup root: $BACKUP_ROOT"
BACKUP_ROOT_REAL="$(cd "$BACKUP_ROOT" && pwd -P)" \
  || fail "cannot resolve backup root: $BACKUP_ROOT"
case "$BACKUP_ROOT_REAL" in
  "$ROOT_REAL"|"$ROOT_REAL"/*) fail "BACKUP_ROOT must be outside git checkout (got $BACKUP_ROOT_REAL). Set BACKUP_ROOT to a protected external path." ;;
esac

mkdir -p "$OUT" || fail "cannot create backup directory: $OUT"
[ -d "$OUT" ] || fail "backup directory was not created: $OUT"

# Secure permissions are mandatory; do not continue with a world-readable backup.
chmod 700 "$BACKUP_ROOT" || fail "cannot set 700 on backup root: $BACKUP_ROOT"
chmod 700 "$OUT" || fail "cannot set 700 on backup output: $OUT"
ok "backup directories secured (700)"

# Read DB vars from .env without exporting to shell history/logs
DB_NAME=$(grep '^DB_DATABASE=' .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
DB_USER=$(grep '^DB_USERNAME=' .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
DB_PASS=$(grep '^DB_PASSWORD=' .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
DB_NAME=${DB_NAME:-taisartownhub}
DB_USER=${DB_USER:-taisar}

[ -n "$DB_NAME" ] || fail "DB_DATABASE is empty"
[ -n "$DB_USER" ] || fail "DB_USERNAME is empty"
[ -n "$DB_PASS" ] || fail "DB_PASSWORD is empty; refusing an unauthenticated dump"

echo "[BACKUP] Creating MySQL dump"
if ! docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql \
  mysqldump --single-transaction --routines --triggers --databases "$DB_NAME" -u "$DB_USER" \
  | gzip > "$OUT/db.sql.gz"; then
  rm -f -- "$OUT/db.sql.gz"
  fail "DB dump command failed"
fi

[ -s "$OUT/db.sql.gz" ] || fail "DB dump empty"
gzip -t "$OUT/db.sql.gz" || fail "DB dump gzip integrity check failed"
ok "DB dump created and verified"

# Detect initial install / no previous application data
TABLE_COUNT=$(docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql \
  mysql -N -B -u "$DB_USER" -D "$DB_NAME" \
  -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name NOT LIKE 'phpmyadmin%';") \
  || fail "cannot query table count for $DB_NAME"
TABLE_COUNT=$(printf '%s' "$TABLE_COUNT" | tr -d '\r')
case "$TABLE_COUNT" in
  ''|*[!0-9]*) fail "unexpected table count: $TABLE_COUNT" ;;
esac
INITIAL_INSTALL="false"
if [ "$TABLE_COUNT" = "0" ]; then
  INITIAL_INSTALL="true"
  ok "No previous application tables detected; recording initial-install backup"
fi

resolve_volume() {
  local key="$1" name=""
  name=$(docker compose config --format json 2>/dev/null \
    | python3 -c "import json,sys; c=json.load(sys.stdin); print(c.get('volumes',{}).get('$key',{}).get('name',''))" 2>/dev/null) || name=""
  if [ -z "$name" ]; then
    name=$(docker volume ls -q | grep "_${key}$" | head -n1 || true)
  fi
  if [ -z "$name" ]; then
    name="$key"
  fi
  docker volume inspect "$name" >/dev/null 2>&1 || { echo "[BACKUP FAIL] volume not found: $name" >&2; return 1; }
  printf '%s\n' "$name"
}

VAULT_VOL=$(resolve_volume private_vault) || fail "cannot resolve private_vault volume"
PUBLIC_VOL=$(resolve_volume public_storage) || fail "cannot resolve public_storage volume"

echo "[BACKUP] Archiving private vault volume ($VAULT_VOL)"
docker run --rm -v "$VAULT_VOL:/data:ro" -v "$OUT":/backup alpine \
  tar -czf /backup/private_vault.tar.gz -C /data . \
  || fail "private_vault archive command failed"
[ -s "$OUT/private_vault.tar.gz" ] || fail "private_vault archive is empty"
gzip -t "$OUT/private_vault.tar.gz" || fail "private_vault archive gzip integrity check failed"
tar -tzf "$OUT/private_vault.tar.gz" >/dev/null || fail "private_vault archive listing failed"

echo "[BACKUP] Archiving public storage volume ($PUBLIC_VOL)"
docker run --rm -v "$PUBLIC_VOL:/data:ro" -v "$OUT":/backup alpine \
  tar -czf /backup/public_storage.tar.gz -C /data . \
  || fail "public_storage archive command failed"
[ -s "$OUT/public_storage.tar.gz" ] || fail "public_storage archive is empty"
gzip -t "$OUT/public_storage.tar.gz" || fail "public_storage archive gzip integrity check failed"
tar -tzf "$OUT/public_storage.tar.gz" >/dev/null || fail "public_storage archive listing failed"

echo "[BACKUP] Recording metadata"
{
  echo "timestamp_utc=$TS"
  echo "git_sha=$(git rev-parse HEAD 2>/dev/null || echo unknown)"
  echo "db_name=$DB_NAME"
  echo "table_count=$TABLE_COUNT"
  echo "initial_install=$INITIAL_INSTALL"
  echo "backup_root=$BACKUP_ROOT"
} > "$OUT/metadata.txt" || fail "cannot write backup metadata"
chmod 600 "$OUT/metadata.txt" || fail "cannot set 600 on backup metadata"

# Checksums make restore-time corruption/tampering detectable.
(
  cd "$OUT" || exit 1
  sha256sum db.sql.gz private_vault.tar.gz public_storage.tar.gz metadata.txt > SHA256SUMS || exit 1
  chmod 600 SHA256SUMS || exit 1
  sha256sum -c SHA256SUMS >/dev/null || exit 1
) || fail "backup checksum generation/verification failed"
ok "checksums generated and verified (SHA256SUMS)"

# Retention: do NOT auto-delete unless explicitly configured.
if [ -n "${BACKUP_RETENTION_DAYS:-}" ]; then
  case "$BACKUP_RETENTION_DAYS" in
    ''|*[!0-9]*) fail "BACKUP_RETENTION_DAYS must be a positive integer" ;;
  esac
  [ "$BACKUP_RETENTION_DAYS" -gt 0 ] || fail "BACKUP_RETENTION_DAYS must be greater than 0"
  echo "[BACKUP] Applying retention: ${BACKUP_RETENTION_DAYS} days"
  find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -mtime +"$BACKUP_RETENTION_DAYS" -print -exec rm -rf {} \; \
    || fail "retention cleanup failed"
fi

ok "Backup complete: $OUT"
