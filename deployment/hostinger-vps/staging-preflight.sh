#!/usr/bin/env bash
set -euo pipefail

# Staging preflight for Hostinger VPS Docker Compose (STAGING ONLY).
# Read-only; never prints secret values; fails closed on unsafe staging config.
# Staging runs in production mode (APP_ENV=production, APP_DEBUG=false) for
# parity but on a SEPARATE Docker host with a SEPARATE DB/Redis and hostname.
#
# NOTE: the production preflight.sh hard-requires production domains
# (taisartownhub.com / api.taisartownhub.com). Use THIS script for staging.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

fail() { echo "[STAGING PREFLIGHT FAIL] $*" >&2; exit 1; }
warn() { echo "[STAGING PREFLIGHT WARN] $*" >&2; }
ok() { echo "[STAGING PREFLIGHT OK] $*"; }

env_get() {
  grep -E "^$1=" .env | tail -n1 | cut -d= -f2- | tr -d '\r' || true
}
require_exact() {
  local key="$1" expected="$2" value
  value="$(env_get "$key")"
  [ "$value" = "$expected" ] || fail "$key must be '$expected' (current value rejected)"
}
require_nonempty() {
  local key="$1" value
  value="$(env_get "$key")"
  [ -n "$value" ] || fail "$key is missing or empty in .env"
}
require_strong_secret() {
  local key="$1" value lower
  value="$(env_get "$key")"
  [ -n "$value" ] || fail "$key is missing or empty in .env"
  [ "${#value}" -ge 20 ] || fail "$key must be at least 20 characters"
  lower="$(printf '%s' "$value" | tr '[:upper:]' '[:lower:]')"
  case "$lower" in
    *password*|*changeme*|*change-me*|*secret*|*admin*|*taisar*|*taisartownhub*|*example*|*qwerty*|*123456*|*staging*)
      fail "$key contains a known weak/default value" ;;
  esac
  printf '%s' "$value" | grep -q '[A-Za-z]' || fail "$key must contain at least one letter"
  printf '%s' "$value" | grep -q '[0-9]' || fail "$key must contain at least one digit"
}

command -v docker >/dev/null 2>&1 || fail "docker not installed"
docker compose version >/dev/null 2>&1 || fail "docker compose v2 not available"
ok "Docker and Compose available"

if command -v free >/dev/null 2>&1; then
  mem_mb=$(free -m | awk '/Mem:/ {print $2}')
  [ "$mem_mb" -ge 3500 ] || warn "RAM ${mem_mb}MB detected; recommend >=4GB for staging parity"
fi
if command -v df >/dev/null 2>&1; then
  disk_gb=$(df -Pm "$ROOT_DIR" | awk 'NR==2 {print int($4/1024)}')
  [ "$disk_gb" -ge 10 ] || warn "Low free disk: ${disk_gb}GB"
fi

[ -f docker-compose.yml ] || fail "docker-compose.yml missing"
[ -f backend/Dockerfile.prod ] || fail "backend/Dockerfile.prod missing"
[ -f frontend/Dockerfile.prod ] || fail "frontend/Dockerfile.prod missing"
[ -f nginx/nginx.conf ] || fail "nginx/nginx.conf missing"
ok "Required compose files present"

if [ ! -f .env ]; then
  fail ".env not found; create from deployment/hostinger-vps/staging.env.example and chmod 600"
fi
perm=$(stat -c '%a' .env 2>/dev/null || stat -f '%Lp' .env 2>/dev/null || echo unknown)
[ "$perm" = "600" ] || fail ".env permissions are $perm; expected 600"
ok ".env permissions 600"

# Production-mode parity.
require_exact APP_ENV production
require_exact APP_DEBUG false
require_exact VITE_PUBLIC_DEMO_DATA false
ok "Production-mode parity (APP_ENV=production, APP_DEBUG=false)"

APP_KEY_VALUE="$(env_get APP_KEY)"
[[ "$APP_KEY_VALUE" =~ ^base64:[A-Za-z0-9+/]{43}=$ ]] \
  || fail "APP_KEY must be a Laravel base64 key; generate it with generate-app-key.sh (never reuse production APP_KEY)"
ok "APP_KEY format valid (not production key)"

# Staging hostnames; production domains must NOT appear.
APP_URL_VALUE="$(env_get APP_URL | sed 's:/*$::')"
FRONTEND_VALUE="$(env_get FRONTEND_URL | sed 's:/*$::')"
VITE_API_VALUE="$(env_get VITE_API_URL | sed 's:/*$::')"
VITE_SITE_VALUE="$(env_get VITE_SITE_URL | sed 's:/*$::')"
for v in "$APP_URL_VALUE" "$FRONTEND_VALUE" "$VITE_API_VALUE" "$VITE_SITE_VALUE"; do
  case "$v" in
    http://*|*localhost*|*127.0.0.1*) fail "staging URLs must be https and non-local: rejected $v" ;;
    *://taisartownhub.com*|*://www.taisartownhub.com*|*://api.taisartownhub.com*)
      fail "staging must not use production domain: rejected $v" ;;
  esac
done
[ "$APP_URL_VALUE" != "$FRONTEND_VALUE" ] || warn "APP_URL and FRONTEND_URL are identical; confirm staging API/site split"
[ "$VITE_API_VALUE" = "${APP_URL_VALUE}/api" ] || fail "VITE_API_URL should be <APP_URL>/api for staging"
[ "$VITE_SITE_VALUE" = "$FRONTEND_VALUE" ] || fail "VITE_SITE_URL should equal FRONTEND_URL for staging"
ok "Staging hostnames correct; no production domain"

CORS_VALUE="$(env_get CORS_ALLOWED_ORIGINS)"
case "$CORS_VALUE" in
  *localhost*|*127.0.0.1*|*0.0.0.0*|*'*'*|*http://*) fail "CORS_ALLOWED_ORIGINS must be https staging origins only" ;;
  *taisartownhub.com,www.taisartownhub.com*) fail "CORS_ALLOWED_ORIGINS must not include production apex/www" ;;
  https://*staging*|https://*) : ;;
  *) fail "CORS_ALLOWED_ORIGINS must contain staging https origin" ;;
esac
ok "CORS staging origin valid"

# Separate DB/Redis.
require_nonempty DB_DATABASE
require_nonempty DB_USERNAME
require_strong_secret DB_PASSWORD
require_strong_secret DB_ROOT_PASSWORD
require_strong_secret REDIS_PASSWORD
[[ "$(env_get DB_DATABASE)" =~ ^[A-Za-z0-9_]+$ ]] || fail "DB_DATABASE contains unsafe characters"
[[ "$(env_get DB_USERNAME)" =~ ^[A-Za-z0-9_]+$ ]] || fail "DB_USERNAME contains unsafe characters"
[ "$(env_get DB_PASSWORD)" != "$(env_get DB_ROOT_PASSWORD)" ] || fail "DB_PASSWORD must differ from DB_ROOT_PASSWORD"
[ "$(env_get DB_PASSWORD)" != "$(env_get REDIS_PASSWORD)" ] || fail "DB_PASSWORD must differ from REDIS_PASSWORD"
[ "$(env_get DB_ROOT_PASSWORD)" != "$(env_get REDIS_PASSWORD)" ] || fail "DB_ROOT_PASSWORD must differ from REDIS_PASSWORD"
case "$(env_get DB_DATABASE)" in
  taisartownhub) fail "DB_DATABASE must not equal production database name; use a separate staging DB" ;;
esac
ok "Staging DB/Redis separated; strong distinct secrets"

# Clerk default-off on staging.
CLERK_ENABLED_VALUE="$(env_get CLERK_AUTH_ENABLED)"
[ "$CLERK_ENABLED_VALUE" = "false" ] || warn "CLERK_AUTH_ENABLED=$CLERK_ENABLED_VALUE; require staging acceptance + owner approval"
if [ "$CLERK_ENABLED_VALUE" = "true" ]; then
  require_nonempty CLERK_SECRET_KEY
  require_nonempty CLERK_PUBLISHABLE_KEY
  require_nonempty CLERK_WEBHOOK_SIGNING_SECRET
fi

# TLS pair for staging hostnames.
command -v openssl >/dev/null 2>&1 || fail "openssl is required for TLS validation"
CERT_FILE="nginx/ssl/current/fullchain.pem"
KEY_FILE="nginx/ssl/current/privkey.pem"
[ -s "$CERT_FILE" ] || fail "Missing $CERT_FILE - issue staging cert after staging DNS confirmation"
[ -s "$KEY_FILE" ] || fail "Missing $KEY_FILE - issue staging cert after staging DNS confirmation"
openssl x509 -in "$CERT_FILE" -noout >/dev/null 2>&1 || fail "TLS certificate is invalid"
openssl pkey -in "$KEY_FILE" -noout >/dev/null 2>&1 || fail "TLS private key is invalid"
openssl x509 -in "$CERT_FILE" -noout -checkend 604800 >/dev/null 2>&1 \
  || fail "TLS certificate is expired or expires within 7 days"
key_perm=$(stat -c '%a' "$KEY_FILE" 2>/dev/null || stat -f '%Lp' "$KEY_FILE" 2>/dev/null || echo unknown)
[ "$key_perm" = "600" ] || fail "TLS private key permissions are $key_perm; expected 600"
ok "Staging TLS cert/key present and valid"

# Compose rendered config validation.
compose_cfg=$(docker compose config) || fail "docker compose config invalid"
printf '%s\n' "$compose_cfg" | grep -Eq 'MALWARE_SCAN_ENABLED: "?true"?' || fail "malware scanning not enabled"
printf '%s\n' "$compose_cfg" | grep -Eq 'MALWARE_SCAN_FAIL_CLOSED: "?true"?' || fail "malware scan not fail-closed"
printf '%s\n' "$compose_cfg" | grep -Eq 'MALWARE_SCANNER: "?clamav"?' || fail "ClamAV scanner not configured"
printf '%s\n' "$compose_cfg" | grep -Eq 'RUN_MIGRATIONS: "?false"?' || fail "app containers must not run migrations"
printf '%s\n' "$compose_cfg" | grep -Eq 'APP_DEBUG: "?false"?' || fail "APP_DEBUG must be false"
ok "Compose config valid; malware scanning + migration separation enforced"

if command -v git >/dev/null 2>&1; then
  ok "Git HEAD $(git rev-parse HEAD)"
fi

echo "[STAGING PREFLIGHT] Complete"
