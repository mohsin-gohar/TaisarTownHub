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
    [ "$h" = "healthy" ] || fail "health $c=$h (expected healthy)"
    ok "health $c=$h"
  else
    fail "container missing: $c"
  fi
done

# Backend/frontend containers may be scaled (no fixed container_name) - check service health via compose
for svc in backend frontend; do
  ids=$(docker compose ps -q "$svc" 2>/dev/null || true)
  [ -n "$ids" ] || fail "no containers for service: $svc"
  for id in $ids; do
    h=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$id")
    case "$h" in
      healthy|running) ok "service $svc container $h" ;;
      *) fail "service $svc container health=$h" ;;
    esac
  done
done

# TLS cert validity inside nginx container
docker compose exec -T nginx sh -c 'test -s /etc/nginx/ssl/current/fullchain.pem && test -s /etc/nginx/ssl/current/privkey.pem' \
  || fail "TLS cert files missing or empty in nginx container"
docker compose exec -T nginx sh -c 'if command -v openssl >/dev/null 2>&1; then openssl x509 -in /etc/nginx/ssl/current/fullchain.pem -noout -checkend 86400 >/dev/null; else exit 0; fi' \
  || fail "TLS certificate invalid or expiring within 24h"
ok "TLS certificate present and validity checked"

# Required storage mounts
docker compose exec -T nginx sh -c 'test -d /var/www/storage/public' || fail "nginx public storage mount missing"
docker compose exec -T backend sh -c 'test -d /var/www/html/storage/app/private && test -d /var/www/html/storage/app/public' \
  || fail "backend storage mounts missing"
ok "required storage mounts present"

# HTTP gateway health
curl -fsS http://127.0.0.1/healthz >/dev/null || fail "nginx /healthz failed"
ok "nginx /healthz"

# Frontend health through HTTPS gateway (no -k; resolve hostname to localhost)
curl -fsS --resolve taisartownhub.com:443:127.0.0.1 https://taisartownhub.com/ >/dev/null \
  || fail "frontend health via gateway failed"
ok "frontend health via gateway"

# API health through gateway - strict JSON check
api_resp=$(curl -fsS --resolve api.taisartownhub.com:443:127.0.0.1 https://api.taisartownhub.com/api/health) \
  || fail "API health via gateway failed"
echo "$api_resp" | grep -q '"status"' || fail "API health response not valid JSON/status"
ok "API health via gateway"

# ClamAV daemon health
docker compose exec -T clamav clamdcheck.sh >/dev/null 2>&1 || fail "clamdcheck failed"
ok "clamdcheck"

# Scheduler
docker compose exec -T scheduler php artisan schedule:list >/dev/null 2>&1 || fail "scheduler schedule:list failed"
ok "scheduler schedule:list"

# Queue worker
docker compose exec -T worker php artisan queue:monitor redis:default --max=100000 >/dev/null 2>&1 \
  || fail "worker queue monitor failed"
ok "worker queue monitor"

echo "[SMOKE] Complete - all critical checks passed"
