#!/usr/bin/env bash
set -uo pipefail

# Bootstrap Let's Encrypt TLS certs for the TaisarTownHub VPS Compose stack.
# Requires DNS A records to point to this VPS BEFORE running.
# Does NOT change DNS. Does NOT run migrations or any app deployment.
# Certificates are installed as a versioned release with ONE atomic symlink
# switch; nginx is restored to its original state on any failure/interruption.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

# shellcheck source=deployment/hostinger-vps/tls-lib.sh
source "$ROOT_DIR/deployment/hostinger-vps/tls-lib.sh"

EMAIL=""
CONFIRM_DNS="false"
CERT_NAME="taisartownhub.com"
LE_DIR="${TLS_LE_DIR:-/etc/letsencrypt/live/${CERT_NAME}}"
DST_DIR="$ROOT_DIR/nginx/ssl"
REQUIRED_SANS=(taisartownhub.com www.taisartownhub.com api.taisartownhub.com)

NGINX_WAS_RUNNING="false"
NGINX_CONTAINER_EXISTS="false"
NGINX_STOPPED_BY_US="false"
CERT_SWITCHED="false"
PREVIOUS_RELEASE=""
RECOVERY_DONE="false"
EXIT_CODE=0

usage() {
  cat <<EOF
Usage: $0 --email <admin@example.com> --confirm-dns
Prerequisites: DNS A records for the three production hostnames point here,
ports 80/443 are reachable, certbot and docker compose v2 are installed.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --email) EMAIL="${2:-}"; shift 2 || { echo "[TLS FAIL] --email needs a value" >&2; exit 2; } ;;
    --confirm-dns) CONFIRM_DNS="true"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "[TLS FAIL] unknown argument: $1" >&2; usage; exit 2 ;;
  esac
done

log() { echo "[TLS] $*"; }
fail() { echo "[TLS FAIL] $*" >&2; EXIT_CODE=1; return 1; }

nginx_is_running() {
  docker compose ps --status running --services 2>/dev/null | grep -qx nginx
}
nginx_container_exists() {
  docker compose ps -a --services 2>/dev/null | grep -qx nginx
}

recover() {
  local rc=${1:-$EXIT_CODE}
  [ "$RECOVERY_DONE" = "true" ] && exit "$rc"
  RECOVERY_DONE="true"
  trap - EXIT INT TERM
  set +e
  tls_cleanup_staging "$DST_DIR"
  if [ "$rc" -eq 0 ]; then
    exit 0
  fi

  if [ "$CERT_SWITCHED" = "true" ]; then
    log "Rolling back certificate release after failure"
    tls_restore_release "$DST_DIR" "$PREVIOUS_RELEASE" \
      || { echo "[TLS FAIL] certificate rollback failed" >&2; rc=1; }
  fi
  tls_cleanup_staging "$DST_DIR"

  if [ "$NGINX_STOPPED_BY_US" = "true" ] && [ "$NGINX_WAS_RUNNING" = "true" ]; then
    log "Restoring nginx to its original running state"
    if [ "$NGINX_CONTAINER_EXISTS" != "true" ]; then
      echo "[TLS FAIL] nginx container missing; refusing docker compose up" >&2
      rc=1
    else
      docker compose start nginx >/dev/null 2>&1 || { echo "[TLS FAIL] nginx restart failed" >&2; rc=1; }
      sleep 3
      if ! nginx_is_running; then
        echo "[TLS FAIL] nginx not running after restore attempt" >&2
        rc=1
      else
        docker compose exec -T nginx nginx -t >/dev/null 2>&1 \
          || { echo "[TLS FAIL] nginx config test failed during restore" >&2; rc=1; }
        docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 \
          || { echo "[TLS FAIL] nginx reload failed during restore" >&2; rc=1; }
      fi
    fi
  else
    log "nginx original state was stopped; leaving it stopped"
  fi
  exit "$rc"
}

on_exit() { recover "$?"; }
on_signal() { recover 130; }
trap on_exit EXIT
trap on_signal INT TERM

[ -n "$EMAIL" ] || fail "--email is required" || exit 2
[ "$CONFIRM_DNS" = "true" ] || fail "DNS not confirmed; add --confirm-dns only after DNS points here" || exit 2
tls_require_cmd certbot || exit 2
tls_require_cmd openssl || exit 2
tls_require_cmd docker || exit 2
docker compose version >/dev/null 2>&1 || fail "docker compose v2 unavailable" || exit 2

tls_mkdir "$DST_DIR" || exit 2
tls_mkdir "$DST_DIR/releases" || exit 2

if nginx_container_exists; then NGINX_CONTAINER_EXISTS="true"; fi
if nginx_is_running; then NGINX_WAS_RUNNING="true"; fi
log "nginx running before bootstrap: $NGINX_WAS_RUNNING"

if [ "$NGINX_WAS_RUNNING" = "true" ]; then
  log "Stopping nginx for standalone HTTP-01 challenge"
  docker compose stop nginx >/dev/null 2>&1 || fail "failed to stop nginx" || exit 1
  NGINX_STOPPED_BY_US="true"
  sleep 2
fi

log "Requesting certificate via certbot standalone"
certbot certonly --standalone --non-interactive --agree-tos --email "$EMAIL" \
  -d taisartownhub.com -d www.taisartownhub.com -d api.taisartownhub.com \
  || fail "certbot certonly failed; existing certificate preserved" || exit 1

[ -s "$LE_DIR/fullchain.pem" ] || fail "certbot did not produce fullchain.pem" || exit 1
[ -s "$LE_DIR/privkey.pem" ] || fail "certbot did not produce privkey.pem" || exit 1

tls_validate_cert_files "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" \
  || fail "issued certificate validation failed" || exit 1
tls_validate_sans "$LE_DIR/fullchain.pem" "${REQUIRED_SANS[@]}" \
  || fail "issued certificate SAN validation failed" || exit 1

PREVIOUS_RELEASE="$(tls_current_release "$DST_DIR" || true)"
tls_install_release "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" "$DST_DIR" \
  || fail "certificate release installation failed" || exit 1
CERT_SWITCHED="true"

if [ "$NGINX_WAS_RUNNING" = "true" ]; then
  log "Starting nginx with new certificates"
  docker compose start nginx >/dev/null 2>&1 || fail "nginx failed to start after install" || exit 1
  NGINX_STOPPED_BY_US="false"
  sleep 3
  nginx_is_running || fail "nginx not running after certificate install" || exit 1
  docker compose exec -T nginx nginx -t >/dev/null 2>&1 || fail "nginx config test failed" || exit 1
  docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 || fail "nginx reload failed" || exit 1
fi

tls_cleanup_staging "$DST_DIR"
tls_ok "TLS bootstrap complete (release: ${TLS_LAST_RELEASE:-none})"
exit 0
