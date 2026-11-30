#!/usr/bin/env bash
set -euo pipefail

# Preflight checks for Hostinger VPS Docker Compose deployment.
# Read-only checks; does not modify production state.
# Fails closed on unsafe production settings; never prints secret values.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

fail() { echo "[PREFLIGHT FAIL] $*" >&2; exit 1; }
warn() { echo "[PREFLIGHT WARN] $*" >&2; }
ok() { echo "[PREFLIGHT OK] $*"; }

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
    *password*|*changeme*|*change-me*|*secret*|*admin*|*taisar*|*taisartownhub*|*example*|*qwerty*|*123456*)
      fail "$key contains a known weak/default value" ;;
  esac
  printf '%s' "$value" | grep -q '[A-Za-z]' || fail "$key must contain at least one letter"
  printf '%s' "$value" | grep -q '[0-9]' || fail "$key must contain at least one digit"
}

is_production_origin_list() {
  local value="$1" origin
  case "$value" in
    *localhost*|*127.0.0.1*|*0.0.0.0*|*'*'*) return 1 ;;
    *http://*) return 1 ;;
  esac
  IFS=',' read -r -a origins <<< "$value"
  local has_apex="false" has_www="false"
  for origin in "${origins[@]}"; do
    origin="$(printf '%s' "$origin" | tr -d '[:space:]')"
    [ "$origin" = "https://taisartownhub.com" ] && has_apex="true"
    [ "$origin" = "https://www.taisartownhub.com" ] && has_www="true"
  done
  [ "$has_apex" = "true" ] && [ "$has_www" = "true" ]
}

command -v docker >/dev/null 2>&1 || fail "docker not installed"
docker compose version >/dev/null 2>&1 || fail "docker compose v2 not available"
ok "Docker and Compose available"

# Disk/RAM sanity (non-fatal warnings)
if command -v free >/dev/null 2>&1; then
  mem_mb=$(free -m | awk '/Mem:/ {print $2}')
  [ "$mem_mb" -ge 3500 ] || warn "RAM ${mem_mb}MB detected; ClamAV+MySQL+Redis+PHP may need >=4GB"
  ok "RAM ${mem_mb}MB"
fi
if command -v df >/dev/null 2>&1; then
  disk_gb=$(df -Pm "$ROOT_DIR" | awk 'NR==2 {print int($4/1024)}')
  [ "$disk_gb" -ge 10 ] || warn "Low free disk: ${disk_gb}GB"
  ok "Free disk ${disk_gb}GB"
fi

[ -f docker-compose.yml ] || fail "docker-compose.yml missing"
[ -f backend/Dockerfile.prod ] || fail "backend/Dockerfile.prod missing"
[ -f frontend/Dockerfile.prod ] || fail "frontend/Dockerfile.prod missing"
[ -f nginx/nginx.conf ] || fail "nginx/nginx.conf missing"
ok "Required compose files present"

# .env checks (no secret values printed)
if [ ! -f .env ]; then
  fail ".env not found in repo root; create it from deployment/hostinger-vps/.env.example and chmod 600"
fi
perm=$(stat -c '%a' .env 2>/dev/null || stat -f '%Lp' .env 2>/dev/null || echo unknown)
[ "$perm" = "600" ] || fail ".env permissions are $perm; expected 600"
ok ".env permissions 600"

require_exact APP_ENV production
require_exact APP_DEBUG false
require_exact VITE_PUBLIC_DEMO_DATA false

APP_KEY_VALUE="$(env_get APP_KEY)"
[[ "$APP_KEY_VALUE" =~ ^base64:[A-Za-z0-9+/]{43}=$ ]] \
  || fail "APP_KEY must be a Laravel base64 key (32 bytes); generate it with generate-app-key.sh"
ok "APP_KEY format valid"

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
ok "Database/Redis credentials present, strong and distinct"

[ "$(env_get APP_URL | sed 's:/*$::')" = "https://api.taisartownhub.com" ] \
  || fail "APP_URL must be https://api.taisartownhub.com"
[ "$(env_get FRONTEND_URL | sed 's:/*$::')" = "https://taisartownhub.com" ] \
  || fail "FRONTEND_URL must be https://taisartownhub.com"
[ "$(env_get VITE_API_URL | sed 's:/*$::')" = "https://api.taisartownhub.com/api" ] \
  || fail "VITE_API_URL must be https://api.taisartownhub.com/api"
[ "$(env_get VITE_SITE_URL | sed 's:/*$::')" = "https://taisartownhub.com" ] \
  || fail "VITE_SITE_URL must be https://taisartownhub.com"
ok "Production URLs correct"

CORS_VALUE="$(env_get CORS_ALLOWED_ORIGINS)"
is_production_origin_list "$CORS_VALUE" \
  || fail "CORS_ALLOWED_ORIGINS must contain the production apex+www HTTPS origins and no localhost/http/wildcard"
SANCTUM_VALUE="$(env_get SANCTUM_STATEFUL_DOMAINS | tr -d '[:space:]')"
[ "$SANCTUM_VALUE" = "taisartownhub.com,www.taisartownhub.com" ] \
  || fail "SANCTUM_STATEFUL_DOMAINS must be exactly taisartownhub.com,www.taisartownhub.com (no localhost/http)"
ok "CORS/Sanctum production domains valid"

if grep -q '^TRUSTED_PROXIES=' .env; then
  case "$(env_get TRUSTED_PROXIES)" in
    '*'|*0.0.0.0/0*) fail "TRUSTED_PROXIES must not trust every proxy" ;;
  esac
fi
if grep -q '^SESSION_SECURE_COOKIE=' .env; then
  require_exact SESSION_SECURE_COOKIE true
fi
ok "Proxy/session hardening checked"

# TLS certificate pair, SANs, expiry and private-key permissions.
command -v openssl >/dev/null 2>&1 || fail "openssl is required for TLS validation"
CERT_FILE="nginx/ssl/current/fullchain.pem"
KEY_FILE="nginx/ssl/current/privkey.pem"
[ -s "$CERT_FILE" ] || fail "Missing $CERT_FILE - run deployment/hostinger-vps/tls-bootstrap.sh after DNS confirmation"
[ -s "$KEY_FILE" ] || fail "Missing $KEY_FILE - run deployment/hostinger-vps/tls-bootstrap.sh after DNS confirmation"

openssl x509 -in "$CERT_FILE" -noout >/dev/null 2>&1 || fail "TLS certificate is invalid"
openssl pkey -in "$KEY_FILE" -noout >/dev/null 2>&1 || fail "TLS private key is invalid"
cert_pub=$(openssl x509 -in "$CERT_FILE" -noout -pubkey 2>/dev/null | openssl pkey -pubin -outform PEM 2>/dev/null) \
  || fail "cannot read certificate public key"
key_pub=$(openssl pkey -in "$KEY_FILE" -pubout -outform PEM 2>/dev/null) \
  || fail "cannot read private key public key"
[ "$cert_pub" = "$key_pub" ] || fail "TLS certificate/private key mismatch"
openssl x509 -in "$CERT_FILE" -noout -checkend 604800 >/dev/null 2>&1 \
  || fail "TLS certificate is expired or expires within 7 days"

sans=$(openssl x509 -in "$CERT_FILE" -noout -ext subjectAltName 2>/dev/null) \
  || fail "cannot read TLS SAN extension"
for host in taisartownhub.com www.taisartownhub.com api.taisartownhub.com; do
  printf '%s\n' "$sans" | grep -Eq "DNS:${host}(,|$|[[:space:]])" \
    || fail "TLS certificate missing required SAN: $host"
done

key_perm=$(stat -c '%a' "$KEY_FILE" 2>/dev/null || stat -f '%Lp' "$KEY_FILE" 2>/dev/null || echo unknown)
[ "$key_perm" = "600" ] || fail "TLS private key permissions are $key_perm; expected 600"
cert_perm=$(stat -c '%a' "$CERT_FILE" 2>/dev/null || stat -f '%Lp' "$CERT_FILE" 2>/dev/null || echo unknown)
[ "$cert_perm" = "644" ] || fail "TLS certificate permissions are $cert_perm; expected 644"
ok "TLS certificate/key pair, SANs, expiry and permissions valid"

# Docker compose config validation. The rendered config is authoritative:
# compose hardcodes fail-closed malware scanning, so verify what will actually
# be deployed rather than trusting an ignored .env override.
compose_cfg=$(docker compose config) || fail "docker compose config invalid"
printf '%s\n' "$compose_cfg" | grep -Eq 'MALWARE_SCAN_ENABLED: "?true"?' \
  || fail "rendered compose config does not enable malware scanning"
printf '%s\n' "$compose_cfg" | grep -Eq 'MALWARE_SCAN_FAIL_CLOSED: "?true"?' \
  || fail "rendered compose config does not fail closed on malware scan errors"
printf '%s\n' "$compose_cfg" | grep -Eq 'MALWARE_SCANNER: "?clamav"?' \
  || fail "rendered compose config does not use the ClamAV scanner"
printf '%s\n' "$compose_cfg" | grep -Eq 'RUN_MIGRATIONS: "?false"?' \
  || fail "rendered compose config allows application containers to run migrations"
printf '%s\n' "$compose_cfg" | grep -Eq 'SESSION_SECURE_COOKIE: "?true"?' \
  || fail "rendered compose config does not enforce secure session cookies"
printf '%s\n' "$compose_cfg" | grep -Eq 'APP_DEBUG: "?false"?' \
  || fail "rendered compose config does not force APP_DEBUG=false"
ok "Docker compose config valid; malware scanning, migration separation and secure cookies enforced"

# Git state
if command -v git >/dev/null 2>&1; then
  sha=$(git rev-parse HEAD)
  ok "Git HEAD $sha"
  if [ -n "$(git status --porcelain)" ]; then
    warn "Working tree is dirty; deploy.sh should refuse unless explicitly overridden"
  fi
fi

echo "[PREFLIGHT] Complete"
