#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

fail() { echo "[SMOKE FAIL] $*" >&2; exit 1; }
ok() { echo "[SMOKE OK] $*"; }

docker compose ps >/dev/null 2>&1 || fail "docker compose ps failed"

# Required services
for svc in mysql redis clamav backend frontend nginx worker scheduler; do
  status=$(docker compose ps --status running --services | grep -x "$svc" || true)
  [ -n "$status" ] || fail "service not running: $svc"
  ok "running: $svc"
done

# Health checks for services with healthcheck
for c in taisartownhub-mysql taisartownhub-redis taisartownhub-clamav taisartownhub-nginx taisartownhub-worker taisartownhub-scheduler; do
  if docker inspect "$c" >/dev/null 2>&1; then
    h=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$c")
    case "$h" in
      healthy|none) ok "health $c=$h" ;;
      *) fail "health $c=$h" ;;
    esac
  fi
done

# HTTP gateway
curl -fsS http://127.0.0.1/healthz >/dev/null || fail "nginx /healthz failed"
ok "nginx /healthz"

# API health through gateway (HTTPS may require valid cert; try http redirect/host header carefully)
# On a real VPS with TLS certs, use https://api.taisartownhub.com/api/health
API_HEALTH_URL="${API_HEALTH_URL:-https://127.0.0.1/api/health}"
if curl -kfsS -H 'Host: api.taisartownhub.com' "$API_HEALTH_URL" >/dev/null 2>&1; then
  ok "API health via gateway"
else
  echo "[SMOKE WARN] API health check failed at $API_HEALTH_URL (verify cert/DNS/host routing)" >&2
fi

# ClamAV basic ping
docker compose exec -T clamav clamdcheck.sh >/dev/null 2>&1 && ok "clamdcheck" || fail "clamdcheck failed"

# Scheduler list
docker compose exec -T scheduler php artisan schedule:list >/dev/null 2>&1 && ok "scheduler schedule:list" || fail "scheduler schedule:list failed"

# Queue monitor
docker compose exec -T worker php artisan queue:monitor redis:default --max=100000 >/dev/null 2>&1 && ok "worker queue monitor" || echo "[SMOKE WARN] worker queue monitor returned non-zero" >&2

echo "[SMOKE] Complete"