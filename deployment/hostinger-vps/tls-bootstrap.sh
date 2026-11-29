#!/usr/bin/env bash
set -euo pipefail

# Bootstrap Let's Encrypt TLS certs for TaisarTownHub VPS.
# Requires DNS A records to point to this VPS BEFORE running.
# Does NOT change DNS. Does NOT disable HTTPS verification.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

# shellcheck source=deployment/hostinger-vps/tls-lib.sh
source "$ROOT_DIR/deployment/hostinger-vps/tls-lib.sh"

EMAIL=""
CONFIRM_DNS="false"
CERT_NAME="taisartownhub.com"
LE_DIR="/etc/letsencrypt/live/${CERT_NAME}"
DST_DIR="$ROOT_DIR/nginx/ssl"
REQUIRED_SANS=(taisartownhub.com www.taisartownhub.com api.taisartownhub.com)
NGINX_WAS_RUNNING="false"
NGINX_CONTAINER_EXISTS="false"
RESTORE_ATTEMPTED="false"
NGINX_RESTORED="false"

usage() {
  cat <<EOF
Usage: $0 --email <admin@example.com> --confirm-dns

Prerequisites:
  - DNS A records for taisartownhub.com, www.taisartownhub.com, api.taisartownhub.com point to this VPS IP.
  - Ports 80/443 reachable for HTTP-01 challenge.
  - certbot and docker compose installed.
This script records nginx state, stops nginx only if needed, restores original state on failure, validates certs, installs atomically.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --email) EMAIL="${2:-}"; shift 2 ;;
    --confirm-dns) CONFIRM_DNS="true"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Unknown arg: $1" >&2; usage; exit 1 ;;
  esac
done

log() { echo "[TLS] $*"; }
fail() { echo "[TLS FAIL] $*" >&2; exit 1; }

nginx_is_running() { docker compose ps --status running --services 2>/dev/null | grep -qx nginx; }
nginx_container_exists() { docker compose ps -a --services 2>/dev/null | grep -qx nginx; }

restore_nginx() {
  local rc=$?
  [ "$RESTORE_ATTEMPTED" = "true" ] && exit "$rc"
  RESTORE_ATTEMPTED="true"
  set +e
  tls_cleanup_tmp "$DST_DIR"
  if [ "$NGINX_WAS_RUNNING" = "true" ]; then
    if [ "$NGINX_RESTORED" = "true" ] && nginx_is_running; then
      exit "$rc"
    fi
    log "Restoring nginx to original running state"
    if [ "$NGINX_CONTAINER_EXISTS" = "true" ]; then
      docker compose start nginx >/dev/null 2>&1
      start_rc=$?
    else
      echo "[TLS FAIL] nginx was running before but container missing; refusing docker compose up" >&2
      start_rc=1
    fi
    if [ $start_rc -ne 0 ]; then
      echo "[TLS FAIL] nginx failed to restart" >&2
      rc=1
    else
      sleep 3
      if ! nginx_is_running; then
        echo "[TLS FAIL] nginx not running after restore attempt" >&2
        rc=1
      else
        docker compose exec -T nginx nginx -t >/dev/null 2>&1 || rc=1
        docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 || rc=1
        [ "$rc" -eq 0 ] || echo "[TLS FAIL] nginx reload/config check failed during restore" >&2
      fi
    fi
  else
    log "nginx was not running before bootstrap; leaving it stopped"
  fi
  exit "$rc"
}
trap restore_nginx EXIT INT TERM

[ -n "$EMAIL" ] || fail "--email is required"
[ "$CONFIRM_DNS" = "true" ] || fail "DNS not confirmed. Add --confirm-dns only after A records for taisartownhub.com, www.taisartownhub.com, api.taisartownhub.com point to this VPS."
tls_require_cmd certbot
tls_require_cmd openssl
tls_require_cmd docker
docker compose version >/dev/null 2>&1 || fail "docker compose v2 not available"

mkdir -p "$DST_DIR"
chmod 700 "$DST_DIR"

if nginx_container_exists; then NGINX_CONTAINER_EXISTS="true"; fi
if nginx_is_running; then NGINX_WAS_RUNNING="true"; fi
log "nginx running before bootstrap: $NGINX_WAS_RUNNING"

if [ "$NGINX_WAS_RUNNING" = "true" ]; then
  log "Stopping nginx for standalone certbot challenge"
  docker compose stop nginx || fail "failed to stop nginx"
  sleep 2
fi

log "Requesting certificate via certbot standalone"
certbot certonly --standalone --non-interactive --agree-tos --email "$EMAIL" \
  -d taisartownhub.com -d www.taisartownhub.com -d api.taisartownhub.com || fail "certbot certonly failed; existing certificates preserved"

[ -s "$LE_DIR/fullchain.pem" ] || fail "certbot did not produce fullchain.pem"
[ -s "$LE_DIR/privkey.pem" ] || fail "certbot did not produce privkey.pem"

tls_validate_cert_files "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" || fail "issued certificate validation failed"
tls_validate_sans "$LE_DIR/fullchain.pem" "${REQUIRED_SANS[@]}" || fail "issued certificate SAN validation failed"
tls_atomic_install "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" "$DST_DIR" || fail "atomic certificate install failed"
tls_cleanup_tmp "$DST_DIR"

if [ "$NGINX_WAS_RUNNING" = "true" ]; then
  log "Starting nginx with new certificates"
  docker compose start nginx || fail "nginx failed to start after certificate install"
  sleep 3
  nginx_is_running || fail "nginx not running after certificate install"
  docker compose exec -T nginx nginx -t >/dev/null 2>&1 || fail "nginx config test failed after certificate install"
  docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 || fail "nginx reload failed after certificate install"
  NGINX_RESTORED="true"
  tls_ok "nginx restarted/reloaded with validated certificates"
else
  log "nginx was not running before bootstrap; certificates installed, nginx left stopped"
fi

tls_ok "TLS bootstrap complete"