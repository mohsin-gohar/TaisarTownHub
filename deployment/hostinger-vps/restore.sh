#!/usr/bin/env bash
set -euo pipefail

# Restore a backup created by backup.sh. DANGEROUS if pointed at production.
# Requires explicit confirmation. Validates every artifact and the target DB
# name BEFORE stopping application services or overwriting anything.
# Database migrations are NOT reversed automatically; deploy the matching code
# revision and run migrations after restore.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

BACKUP_DIR=""
CONFIRM=""

usage() {
  cat <<EOF
Usage: $0 --backup-dir <path> --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES
Restores MySQL dump and storage volumes from a backup directory created by backup.sh.
The backup metadata db_name must match DB_DATABASE in .env.
Test on an isolated environment first.
EOF
}

fail() { echo "[RESTORE FAIL] $*" >&2; exit 1; }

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
[ -d "$BACKUP_DIR" ] || fail "backup dir not found"
[ -f .env ] || fail ".env missing"

DB_NAME=$(grep '^DB_DATABASE=' .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
DB_USER=$(grep '^DB_USERNAME=' .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
DB_PASS=$(grep '^DB_PASSWORD=' .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
DB_NAME=${DB_NAME:-taisartownhub}
DB_USER=${DB_USER:-taisar}
[ -n "$DB_PASS" ] || fail "DB_PASSWORD is empty"

# ---- Validate the complete backup before touching production -------------
[ -s "$BACKUP_DIR/db.sql.gz" ] || fail "db.sql.gz missing/empty"
[ -s "$BACKUP_DIR/private_vault.tar.gz" ] || fail "private_vault.tar.gz missing/empty"
[ -s "$BACKUP_DIR/public_storage.tar.gz" ] || fail "public_storage.tar.gz missing/empty"
[ -s "$BACKUP_DIR/metadata.txt" ] || fail "metadata.txt missing/empty"
[ -s "$BACKUP_DIR/SHA256SUMS" ] || fail "SHA256SUMS missing; create a new backup with the current backup.sh"

( cd "$BACKUP_DIR" && sha256sum -c SHA256SUMS >/dev/null ) \
  || fail "backup checksum verification failed (corrupt or tampered archive)"

for artifact in db.sql.gz private_vault.tar.gz public_storage.tar.gz; do
  gzip -t "$BACKUP_DIR/$artifact" || fail "$artifact gzip integrity check failed"
done
tar -tzf "$BACKUP_DIR/private_vault.tar.gz" >/dev/null || fail "private_vault archive listing failed"
tar -tzf "$BACKUP_DIR/public_storage.tar.gz" >/dev/null || fail "public_storage archive listing failed"

META_DB=$(grep '^db_name=' "$BACKUP_DIR/metadata.txt" | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
[ -n "$META_DB" ] || fail "metadata.txt is missing db_name"
[ "$META_DB" = "$DB_NAME" ] \
  || fail "backup db_name '$META_DB' does not match target DB_DATABASE '$DB_NAME'"
echo "[RESTORE] Backup integrity and target DB name validated"

# ---- Resolve and verify target volumes -----------------------------------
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
  docker volume inspect "$name" >/dev/null 2>&1 || fail "volume not found: $name"
  printf '%s\n' "$name"
}

VAULT_VOL=$(resolve_volume private_vault) || fail "cannot resolve private_vault volume"
PUBLIC_VOL=$(resolve_volume public_storage) || fail "cannot resolve public_storage volume"

docker compose ps --status running --services 2>/dev/null | grep -qx mysql \
  || fail "mysql service is not running; start infrastructure before restore"

# ---- Stop application services that could write during restore -----------
SERVICES_WERE_RUNNING=()
while IFS= read -r svc; do
  case "$svc" in
    backend|worker|scheduler|nginx) SERVICES_WERE_RUNNING+=("$svc") ;;
  esac
done < <(docker compose ps --status running --services 2>/dev/null || true)

RESTORE_COMPLETE="false"
on_error() {
  local rc=$?
  if [ "$RESTORE_COMPLETE" != "true" ]; then
    echo "[RESTORE FAIL] Restore did not complete. Application services were stopped (or are being stopped) to avoid serving inconsistent data." >&2
    echo "[RESTORE] Verify with 'docker compose ps'. Investigate the failure, then restore a verified backup or start services manually." >&2
  fi
  exit "$rc"
}
trap on_error EXIT

for svc in "${SERVICES_WERE_RUNNING[@]}"; do
  docker compose stop "$svc" >/dev/null || fail "failed to stop $svc before restore"
done

echo "[RESTORE] Restoring DB $DB_NAME from $BACKUP_DIR/db.sql.gz"
if ! gunzip -c "$BACKUP_DIR/db.sql.gz" \
  | docker compose exec -T -e MYSQL_PWD="$DB_PASS" mysql mysql -u "$DB_USER" "$DB_NAME"; then
  fail "database restore failed"
fi

echo "[RESTORE] Restoring private vault volume $VAULT_VOL"
docker run --rm -v "$VAULT_VOL:/data" -v "$BACKUP_DIR:/backup:ro" alpine \
  sh -c 'set -e; find /data -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +; tar -xzf /backup/private_vault.tar.gz -C /data' \
  || fail "private vault restore failed"

echo "[RESTORE] Restoring public storage volume $PUBLIC_VOL"
docker run --rm -v "$PUBLIC_VOL:/data" -v "$BACKUP_DIR:/backup:ro" alpine \
  sh -c 'set -e; find /data -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +; tar -xzf /backup/public_storage.tar.gz -C /data' \
  || fail "public storage restore failed"

RESTORE_COMPLETE="true"
trap - EXIT

for svc in "${SERVICES_WERE_RUNNING[@]}"; do
  docker compose start "$svc" >/dev/null || fail "restore succeeded but failed to restart $svc"
done

echo "[RESTORE] Complete. Deploy the matching code revision/migrations, then run smoke-test.sh."
