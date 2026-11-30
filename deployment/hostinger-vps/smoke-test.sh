#!/usr/bin/env bash
set -euo pipefail

# Strict production smoke tests. Fails closed: degraded API, unhealthy health-
# checked service, invalid TLS pair, undetected EICAR or missing storage mount
# must never be reported as a successful deployment.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

fail() { echo "[SMOKE FAIL] $*" >&2; exit 1; }
ok() { echo "[SMOKE OK] $*"; }

docker compose ps >/dev/null 2>&1 || fail "docker compose ps failed"

# Required services must be running.
for svc in mysql redis clamav backend frontend nginx worker scheduler; do
  status=$(docker compose ps --status running --services | grep -x "$svc" || true)
  [ -n "$status" ] || fail "service not running: $svc"
  ok "running: $svc"
done

# Every service that defines a healthcheck must be healthy, not merely running.
for c in taisartownhub-mysql taisartownhub-redis taisartownhub-clamav taisartownhub-nginx taisartownhub-worker taisartownhub-scheduler; do
  docker inspect "$c" >/dev/null 2>&1 || fail "container missing: $c"
  h=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$c")
  [ "$h" = "healthy" ] || fail "health $c=$h (expected healthy)"
  ok "health $c=$h"
done

# Redis must require authentication: the authenticated ping must work and an
# unauthenticated client must never receive PONG.
[ -f .env ] || fail ".env missing; cannot verify Redis authentication"
REDIS_PASS=$(grep '^REDIS_PASSWORD=' .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true)
[ -n "$REDIS_PASS" ] || fail "REDIS_PASSWORD missing from .env"
redis_pong=$(docker compose exec -T -e REDISCLI_AUTH="$REDIS_PASS" redis redis-cli ping 2>/dev/null | tr -d '\r')
[ "$redis_pong" = "PONG" ] || fail "authenticated Redis ping failed (got '$redis_pong')"
redis_noauth=$(docker compose exec -T redis redis-cli ping 2>&1 | tr -d '\r') || true
case "$redis_noauth" in
  *PONG*) fail "Redis accepts unauthenticated commands" ;;
esac
ok "Redis requires authentication and accepts the configured password"

# Backend/frontend may be scaled. Require healthy when a healthcheck exists;
# only fall back to running when the image genuinely defines no healthcheck.
for svc in backend frontend; do
  ids=$(docker compose ps -q "$svc" 2>/dev/null || true)
  [ -n "$ids" ] || fail "no containers for service: $svc"
  for id in $ids; do
    h=$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$id")
    if [ "$h" = "none" ]; then
      state=$(docker inspect --format='{{.State.Status}}' "$id")
      [ "$state" = "running" ] || fail "service $svc container state=$state"
      ok "service $svc container running (no healthcheck)"
    else
      [ "$h" = "healthy" ] || fail "service $svc container health=$h"
      ok "service $svc container healthy"
    fi
  done
done

command -v openssl >/dev/null 2>&1 || fail "openssl required for TLS verification"
CERT_FILE="nginx/ssl/current/fullchain.pem"
KEY_FILE="nginx/ssl/current/privkey.pem"
[ -s "$CERT_FILE" ] || fail "TLS certificate missing: $CERT_FILE"
[ -s "$KEY_FILE" ] || fail "TLS private key missing: $KEY_FILE"
openssl x509 -in "$CERT_FILE" -noout >/dev/null 2>&1 || fail "TLS certificate invalid"
openssl pkey -in "$KEY_FILE" -noout >/dev/null 2>&1 || fail "TLS private key invalid"
cert_pub=$(openssl x509 -in "$CERT_FILE" -noout -pubkey 2>/dev/null | openssl pkey -pubin -outform PEM 2>/dev/null) \
  || fail "cannot read TLS certificate public key"
key_pub=$(openssl pkey -in "$KEY_FILE" -pubout -outform PEM 2>/dev/null) \
  || fail "cannot read TLS private key public key"
[ "$cert_pub" = "$key_pub" ] || fail "TLS certificate/private key mismatch"
openssl x509 -in "$CERT_FILE" -noout -checkend 604800 >/dev/null 2>&1 \
  || fail "TLS certificate invalid or expiring within 7 days"
sans=$(openssl x509 -in "$CERT_FILE" -noout -ext subjectAltName 2>/dev/null) \
  || fail "cannot read TLS SAN extension"
for host in taisartownhub.com www.taisartownhub.com api.taisartownhub.com; do
  printf '%s\n' "$sans" | grep -Eq "DNS:${host}(,|$|[[:space:]])" \
    || fail "TLS certificate missing required SAN: $host"
done
key_perm=$(stat -c '%a' "$KEY_FILE" 2>/dev/null || stat -f '%Lp' "$KEY_FILE" 2>/dev/null || echo unknown)
[ "$key_perm" = "600" ] || fail "TLS private key permissions are $key_perm; expected 600"
docker compose exec -T nginx sh -c 'test -s /etc/nginx/ssl/current/fullchain.pem && test -s /etc/nginx/ssl/current/privkey.pem' \
  || fail "TLS files not readable through the nginx bind mount"
docker compose exec -T nginx nginx -t >/dev/null 2>&1 || fail "nginx configuration test failed"
ok "TLS pair, SANs, expiry, key permissions and nginx config verified"

# Required storage mounts (writable where the application writes).
docker compose exec -T nginx sh -c 'test -d /var/www/storage/public' || fail "nginx public storage mount missing"
docker compose exec -T -u www-data backend sh -c 'test -d /var/www/html/storage/app/private && test -d /var/www/html/storage/app/public && test -w /var/www/html/storage/app/private && test -w /var/www/html/storage/app/public' \
  || fail "backend storage mounts missing or not writable by www-data"
ok "required storage mounts present and writable"

# Production runtime flags must be present inside the container, not only in .env.
[ "$(docker compose exec -T backend printenv APP_ENV | tr -d '\r')" = "production" ] \
  || fail "backend APP_ENV is not production"
[ "$(docker compose exec -T backend printenv APP_DEBUG | tr -d '\r')" = "false" ] \
  || fail "backend APP_DEBUG is not false"
ok "backend runs with APP_ENV=production and APP_DEBUG=false"

# Malware scanning must remain enabled and fail closed.
[ "$(docker compose exec -T backend printenv MALWARE_SCAN_ENABLED | tr -d '\r')" = "true" ] \
  || fail "backend MALWARE_SCAN_ENABLED is not true"
[ "$(docker compose exec -T backend printenv MALWARE_SCAN_FAIL_CLOSED | tr -d '\r')" = "true" ] \
  || fail "backend MALWARE_SCAN_FAIL_CLOSED is not true"
ok "backend malware scanning enabled and fail-closed"

# HTTP gateway health
body=$(curl -fsS http://127.0.0.1/healthz) || fail "nginx /healthz failed"
[ "$body" = "ok" ] || fail "nginx /healthz returned unexpected body"
ok "nginx /healthz"

# Frontend health through HTTPS gateway (no -k; resolve hostname to localhost)
curl -fsS --resolve taisartownhub.com:443:127.0.0.1 https://taisartownhub.com/ \
  | grep -q 'id="root"' || fail "frontend HTTPS response missing SPA root"
ok "frontend health via gateway"

# API health through gateway - validate the actual healthy value, not just JSON.
api_resp=$(curl -fsS --resolve api.taisartownhub.com:443:127.0.0.1 https://api.taisartownhub.com/api/health) \
  || fail "API health via gateway failed"
printf '%s\n' "$api_resp" | grep -Eq '"status"[[:space:]]*:[[:space:]]*"healthy"' \
  || fail "API health is not healthy (degraded/unexpected response)"
printf '%s\n' "$api_resp" | grep -Eq '"database"[[:space:]]*:[[:space:]]*"[^"]*connected"' \
  || fail "API health database is not connected"
printf '%s\n' "$api_resp" | grep -Eq '"malware_scanning"[^}]*"status"[[:space:]]*:[[:space:]]*"enabled"' \
  || fail "API health reports malware scanning disabled"
printf '%s\n' "$api_resp" | grep -Eq '"fail_closed"[[:space:]]*:[[:space:]]*true' \
  || fail "API health reports malware scanning not fail-closed"
ok "API health healthy (database + malware integration)"

# ClamAV daemon readiness
docker compose exec -T clamav clamdcheck.sh >/dev/null 2>&1 || fail "clamdcheck failed"
ok "clamdcheck"

# Prove detection end-to-end with the standard EICAR test string.
EICAR='X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*'
printf '%s' "$EICAR" | docker compose exec -T clamav sh -c 'cat > /tmp/eicar-smoke.txt' \
  || fail "could not write EICAR test file inside clamav container"
set +e
docker compose exec -T clamav clamdscan --no-summary /tmp/eicar-smoke.txt >/dev/null 2>&1
eicar_rc=$?
set -e
docker compose exec -T clamav rm -f /tmp/eicar-smoke.txt >/dev/null 2>&1 || true
[ "$eicar_rc" -eq 1 ] || fail "ClamAV did not detect EICAR (exit $eicar_rc); scanning is not functional"
ok "ClamAV detected EICAR test file"

# Scheduler
docker compose exec -T scheduler php artisan schedule:list >/dev/null 2>&1 || fail "scheduler schedule:list failed"
ok "scheduler schedule:list"

# Queue worker
docker compose exec -T worker php artisan queue:monitor redis:default --max=100000 >/dev/null 2>&1 \
  || fail "worker queue monitor failed"
ok "worker queue monitor"

echo "[SMOKE] Complete - all critical checks passed"
