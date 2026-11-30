#!/usr/bin/env bash
set -euo pipefail

# Authoritative Docker Compose deployment for Hostinger VPS.
# Idempotent where possible. Does NOT regenerate APP_KEY. Does NOT change DNS.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

PIN_SHA=""
ALLOW_DIRTY="false"
ALLOW_NO_BACKUP="false"

usage() {
  cat <<EOF
Usage: $0 --pin <git-sha> [--allow-dirty] [--allow-no-backup-I-ACCEPT-DATA-LOSS-RISK]
  --pin <git-sha>   Required. Deploy this exact reviewed commit.
  --allow-dirty     Not recommended. Allows dirty working tree.
  --allow-no-backup-I-ACCEPT-DATA-LOSS-RISK
                    DANGEROUS. Production deployments must not use this.
                    Explicit owner override only; backup is required before migrations.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --pin) PIN_SHA="${2:-}"; shift 2 ;;
    --allow-dirty) ALLOW_DIRTY="true"; shift ;;
    --allow-no-backup-I-ACCEPT-DATA-LOSS-RISK) ALLOW_NO_BACKUP="true"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Unknown arg: $1" >&2; usage; exit 1 ;;
  esac
done

fail() { echo "[DEPLOY FAIL] $*" >&2; exit 1; }
ok() { echo "[DEPLOY OK] $*"; }
warn() { echo "[DEPLOY WARN] $*" >&2; }

[ -n "$PIN_SHA" ] || { usage; fail "--pin <git-sha> is required"; }
command -v docker >/dev/null 2>&1 || fail "docker missing"
docker compose version >/dev/null 2>&1 || fail "docker compose v2 missing"
[ -f .env ] || fail ".env missing (chmod 600, see ENVIRONMENT.md)"

# Secret safety checks (no values printed)
perm=$(stat -c '%a' .env 2>/dev/null || stat -f '%Lp' .env 2>/dev/null || echo unknown)
[ "$perm" = "600" ] || fail ".env permissions are $perm; expected 600"

for k in APP_KEY DB_ROOT_PASSWORD DB_PASSWORD REDIS_PASSWORD; do
  grep -q "^${k}=" .env || fail "Missing $k in .env"
  val=$(grep "^${k}=" .env | tail -n1 | cut -d= -f2- | tr -d '\r')
  [ -n "$val" ] || fail "$k is empty in .env"
done

grep -q '^APP_DEBUG=true' .env && fail "APP_DEBUG=true" || true
grep -q '^VITE_PUBLIC_DEMO_DATA=true' .env && fail "VITE_PUBLIC_DEMO_DATA=true is not allowed for production deployment" || true

# Malware scanning/fail-closed must remain enabled (compose hardcodes true; reject explicit disable in .env)
if grep -Eq '^MALWARE_SCAN_ENABLED=false' .env; then fail "MALWARE_SCAN_ENABLED=false is not allowed"; fi
if grep -Eq '^MALWARE_SCAN_FAIL_CLOSED=false' .env; then fail "MALWARE_SCAN_FAIL_CLOSED=false is not allowed"; fi

# TLS certs must exist before starting public nginx
[ -s nginx/ssl/current/fullchain.pem ] || fail "Missing nginx/ssl/current/fullchain.pem (run tls-bootstrap.sh after DNS is confirmed)"
[ -s nginx/ssl/current/privkey.pem ] || fail "Missing nginx/ssl/current/privkey.pem (run tls-bootstrap.sh after DNS is confirmed)"
ok "TLS certificate files present"

# Git checks
git fetch origin --prune
git rev-parse --verify "$PIN_SHA^{commit}" >/dev/null || fail "Unknown commit $PIN_SHA"
git merge-base --is-ancestor "$PIN_SHA" origin/feat/agency-ui-repair-deploy >/dev/null 2>&1 \
  || git branch -r --contains "$PIN_SHA" >/dev/null 2>&1 \
  || warn "Pinned SHA not confirmed on origin/feat/agency-ui-repair-deploy; verify commit provenance"

if [ "$ALLOW_DIRTY" != "true" ] && [ -n "$(git status --porcelain)" ]; then
  fail "Working tree dirty. Commit/stash or use --allow-dirty explicitly."
fi

echo "[DEPLOY] Checking out pinned commit $PIN_SHA"
git checkout "$PIN_SHA"

bash deployment/hostinger-vps/preflight.sh

echo "[DEPLOY] Validating compose config"
docker compose config >/dev/null
ok "docker compose config valid"

echo "[DEPLOY] Building images"
docker compose build --pull

echo "[DEPLOY] Starting infrastructure services (mysql, redis, clamav)"
docker compose up -d mysql redis clamav

echo "[DEPLOY] Waiting for mysql/redis/clamav health"
for i in $(seq 1 60); do
  mysql_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-mysql 2>/dev/null || echo missing)
  redis_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-redis 2>/dev/null || echo missing)
  clam_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-clamav 2>/dev/null || echo missing)
  if [ "$mysql_ok" = "healthy" ] && [ "$redis_ok" = "healthy" ] && [ "$clam_ok" = "healthy" ]; then
    ok "Infrastructure healthy"
    break
  fi
  sleep 5
  if [ "$i" = "60" ]; then
    docker compose ps >&2 || true
    fail "Infra not healthy: mysql=$mysql_ok redis=$redis_ok clamav=$clam_ok"
  fi
done

# Backup before migrations/schema changes. Never skip silently.
if [ "$ALLOW_NO_BACKUP" = "true" ]; then
  warn "DANGEROUS OVERRIDE: proceeding without backup. Owner accepted data-loss risk."
else
  echo "[DEPLOY] Running pre-migration backup"
  bash deployment/hostinger-vps/backup.sh || fail "Backup failed; refusing to run migrations"
  ok "Pre-migration backup complete"
fi

echo "[DEPLOY] Running one-shot migrations"
docker compose run --rm --no-deps migrate
ok "Migrations complete"

echo "[DEPLOY] Starting application services"
docker compose up -d backend frontend worker scheduler nginx

echo "[DEPLOY] Waiting for application health"
for i in $(seq 1 60); do
  nginx_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-nginx 2>/dev/null || echo missing)
  worker_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-worker 2>/dev/null || echo missing)
  sched_ok=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' taisartownhub-scheduler 2>/dev/null || echo missing)
  if [ "$nginx_ok" = "healthy" ] && [ "$worker_ok" = "healthy" ] && [ "$sched_ok" = "healthy" ]; then
    ok "Core app services healthy"
    break
  fi
  sleep 5
  if [ "$i" = "60" ]; then
    docker compose ps >&2 || true
    fail "App services not healthy: nginx=$nginx_ok worker=$worker_ok scheduler=$sched_ok"
  fi
done

docker compose ps

echo "[DEPLOY] Recording release metadata"
RELEASE_DIR="/var/lib/taisartownhub"
mkdir -p "$RELEASE_DIR" 2>/dev/null || RELEASE_DIR="$ROOT_DIR/.deploy"
mkdir -p "$RELEASE_DIR"
{
  echo "deployed_at=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  echo "git_sha=$PIN_SHA"
  docker compose images --format json 2>/dev/null || docker compose images
} > "$RELEASE_DIR/last_release.txt"
ok "Release metadata recorded at $RELEASE_DIR/last_release.txt"

echo "[DEPLOY] Running strict smoke tests"
bash deployment/hostinger-vps/smoke-test.sh || fail "Smoke tests failed"
ok "Deployment successful: $PIN_SHA"
