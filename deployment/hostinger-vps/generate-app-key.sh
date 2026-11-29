#!/usr/bin/env bash
set -euo pipefail

# Generate a Laravel-compatible APP_KEY once for a new installation.
# Works before docker compose config. Never prints the key.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

fail() { echo "[APP_KEY FAIL] $*" >&2; exit 1; }
ok() { echo "[APP_KEY OK] $*"; }

[ -f .env ] || fail ".env not found. Copy deployment/hostinger-vps/.env.example to .env first."

existing=$(grep '^APP_KEY=' .env | tail -n1 | cut -d= -f2- | tr -d '\r')
if [ -n "$existing" ]; then
  fail "APP_KEY already set in .env. Refusing to overwrite. Preserve the existing key."
fi

if command -v openssl >/dev/null 2>&1; then
  key="base64:$(openssl rand -base64 32)"
elif [ -r /dev/urandom ]; then
  key="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
else
  fail "No secure random source found (need openssl or /dev/urandom)."
fi

[ -n "$key" ] || fail "Generated key is empty"

# Write key without printing it
tmp=$(mktemp)
awk -v k="$key" 'BEGIN{done=0} /^APP_KEY=/{print "APP_KEY=" k; done=1; next} {print} END{if(!done) print "APP_KEY=" k}' .env > "$tmp"
mv "$tmp" .env
chmod 600 .env

# Validate compose can read config with the key present (no output)
docker compose config >/dev/null 2>&1 || warn_compose="docker compose config not validated (docker unavailable?)"
ok "APP_KEY generated and written to .env (chmod 600). Key not printed."
if [ -n "${warn_compose:-}" ]; then echo "[APP_KEY WARN] $warn_compose" >&2; fi