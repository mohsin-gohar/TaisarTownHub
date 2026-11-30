#!/usr/bin/env bash
set -euo pipefail

# Preflight checks for Hostinger VPS Docker Compose deployment.
# Read-only checks; does not modify production state.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

fail() { echo "[PREFLIGHT FAIL] $*" >&2; exit 1; }
warn() { echo "[PREFLIGHT WARN] $*" >&2; }
ok() { echo "[PREFLIGHT OK] $*"; }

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

# TLS certs required before public nginx
[ -s nginx/ssl/current/fullchain.pem ] || fail "Missing nginx/ssl/current/fullchain.pem - run deployment/hostinger-vps/tls-bootstrap.sh after DNS confirmation"
[ -s nginx/ssl/current/privkey.pem ] || fail "Missing nginx/ssl/current/privkey.pem - run deployment/hostinger-vps/tls-bootstrap.sh after DNS confirmation"
ok "TLS certificate files present"

# .env checks (no secret values printed)
if [ ! -f .env ]; then
  fail ".env not found in repo root; create it from deployment/hostinger-vps/.env.example and chmod 600"
fi
perm=$(stat -c '%a' .env 2>/dev/null || stat -f '%Lp' .env 2>/dev/null || echo unknown)
[ "$perm" = "600" ] || fail ".env permissions are $perm; expected 600"
ok ".env permissions 600"

for k in APP_KEY DB_ROOT_PASSWORD DB_PASSWORD REDIS_PASSWORD; do
  grep -q "^${k}=" .env || fail "Missing $k in .env"
  val=$(grep "^${k}=" .env | tail -n1 | cut -d= -f2- | tr -d '\r')
  [ -n "$val" ] || fail "$k is empty in .env"
done
ok "Required secrets present"

grep -q '^APP_DEBUG=true' .env && fail "APP_DEBUG=true in .env" || true
grep -q '^VITE_PUBLIC_DEMO_DATA=true' .env && fail "VITE_PUBLIC_DEMO_DATA=true in .env" || true
grep -Eq '^MALWARE_SCAN_ENABLED=false' .env && fail "MALWARE_SCAN_ENABLED=false in .env" || true
grep -Eq '^MALWARE_SCAN_FAIL_CLOSED=false' .env && fail "MALWARE_SCAN_FAIL_CLOSED=false in .env" || true
ok ".env safety invariants checked"

# Docker compose config validation
docker compose config >/dev/null || fail "docker compose config invalid"
ok "docker compose config valid"

# Git state
if command -v git >/dev/null 2>&1; then
  sha=$(git rev-parse HEAD)
  ok "Git HEAD $sha"
  if [ -n "$(git status --porcelain)" ]; then
    warn "Working tree is dirty; deploy.sh should refuse unless explicitly overridden"
  fi
fi

echo "[PREFLIGHT] Complete"
