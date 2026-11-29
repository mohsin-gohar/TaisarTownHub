#!/usr/bin/env bash
set -euo pipefail

# Authoritative Docker Compose deployment for Hostinger VPS.
# Idempotent where possible. Does NOT regenerate APP_KEY. Does NOT change DNS.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

PIN_SHA=""
ALLOW_DIRTY="false"
SKIP_BACKUP="false"

usage() {
  cat <<EOF
Usage: $0 --pin <git-sha> [--allow-dirty] [--skip-backup]
  --pin <git-sha>   Required. Deploy this exact reviewed commit.
  --allow-dirty     Not recommended. Allows dirty working tree.
  --skip-backup     Not recommended. Skips pre-deploy backup.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --pin) PIN_SHA="${2:-}"; shift 2 ;;
    --allow-dirty) ALLOW_DIRTY="true"; shift ;;
    --skip-backup) SKIP_BACKUP="true"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Unknown arg: $1" >&2; usage; exit 1 ;;
  esac
done

[ -n "$PIN_SHA" ] || { echo "[DEPLOY FAIL] --pin <git-sha> is required" >&2; usage; exit 1; }
command -v docker >/dev/null 2>&1 || { echo "[DEPLOY FAIL] docker missing" >&2; exit 1; }
docker compose version >/dev/null 2>&1 || { echo "[DEPLOY FAIL] docker compose v2 missing" >&2; exit 1; }
[ -f .env ] || { echo "[DEPLOY FAIL] .env missing (chmod 600, see ENVIRONMENT.md)" >&2; exit 1; }

# Secret safety checks (no values printed)
perm=$(stat -c '%a' .env 2>/dev/null || stat -f '%Lp' .env 2>/dev/null || echo unknown)
[ "$perm" = "600" ] || echo "[DEPLOY WARN] .env permissions are $perm; expected 600" >&2
for k in APP_KEY DB_ROOT_PASSWORD DB_PASSWORD REDIS_PASSWORD; do
  grep -q "^${k}=" .env || { echo "[DEPLOY FAIL] Missing $k in .env" >&2; exit 1; }
done
grep -q '^APP_DEBUG=true' .env && { echo "[DEPLOY FAIL] APP_DEBUG=true" >&2; exit 1; } || true

# Git checks
git fetch origin --prune
git rev-parse --verify "$PIN_SHA^{commit}" >/dev/null || { echo "[DEPLOY FAIL] Unknown commit $PIN_SHA" >&2; exit 1; }
if [ "$ALLOW_DIRTY" != "true" ] && [ -n "$(git status --porcelain)" ]; then
  echo "[DEPLOY FAIL] Working tree dirty. Commit/stash or use --allow-dirty explicitly." >&2
  exit 1
fi

echo "[DEPLOY] Checking out pinned commit $PIN_SHA"
git checkout "$PIN_SHA"

bash deployment/hostinger-vps/preflight.sh

if [ "$SKIP_BACKUP" != "true" ]; then
  echo "[DEPLOY] Running pre-deploy backup"
  bash deployment/hostinger-vps/backup.sh
else
  echo "[DEPLOY WARN] Skipping backup (--skip-backup). Not recommended." >&2
fi

echo "[DEPLOY] Validating compose config"
docker compose config >/dev/null

echo "[DEPLOY] Building images"
docker compose build --pull

echo "[DEPLOY] Starting infrastructure services"
docker compose up -d mysql redis clamav

echo "[DEPLOY] Waiting for mysql/redis/clamav health"
for i in $(seq 1 60); do
  mysql_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-mysql 2>/dev/null || echo missing)
  redis_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-redis 2>/dev/null || echo missing)
  clam_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-clamav 2>/dev/null || echo missing)
  if [ "$mysql_ok" = "healthy" ] && [ "$redis_ok" = "healthy" ] && [ "$clam_ok" = "healthy" ]; then
    break
  fi
  sleep 5
  if [ "$i" = "60" ]; then
    echo "[DEPLOY FAIL] Infra not healthy: mysql=$mysql_ok redis=$redis_ok clamav=$clam_ok" >&2
    docker compose ps >&2 || true
    exit 1
  fi
done

echo "[DEPLOY] Running one-shot migrations"
docker compose run --rm migrate

echo "[DEPLOY] Starting application services"
docker compose up -d backend frontend nginx worker scheduler

echo "[DEPLOY] Waiting for app health"
sleep 10
docker compose ps

echo "[DEPLOY] Recording release metadata"
mkdir -p .deploy
{
  echo "deployed_at=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  echo "git_sha=$PIN_SHA"
  docker compose images --format json 2>/dev/null || docker compose images
} > .deploy/last_release.txt

echo "[DEPLOY] Running smoke tests"
bash deployment/hostinger-vps/smoke-test.sh || { echo "[DEPLOY FAIL] Smoke tests failed" >&2; exit 1; }

echo "[DEPLOY] Success. Deployed $PIN_SHA"