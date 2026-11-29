#!/usr/bin/env bash
set -euo pipefail

# Reliable TLS renewal for TaisarTownHub Docker Compose deployment.
# Uses certbot standalone: stops nginx to free port 80, restores nginx on exit.
# Never runs DB migrations or full app deployment.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

# shellcheck source=deployment/hostinger-vps/tls-lib.sh
source "$ROOT_DIR/deployment/hostinger-vps/tls-lib.sh"

DRY_RUN="false"
EMAIL=""
CERT_NAME="taisartownhub.com"
LE_DIR="/etc/letsencrypt/live/${CERT_NAME}"
DST_DIR="$ROOT_DIR/nginx/ssl"
REQUIRED_SANS=(taisartownhub.com www.taisartownhub.com api.taisartownhub.com)

NGINX_WAS_RUNNING="false"
NGINX_CONTAINER_EXISTS="false"
RESTORE_ATTEMPTED="false"
NGINX_RESTORED="false"
EXIT_CODE=0

usage() {
  cat <<EOF
Usage: $0 [--dry-run] [--email <admin@example.com>]
Renews Let's Encrypt certs using standalone mode and safely restores nginx.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --dry-run) DRY_RUN="true"; shift ;;
    --email) EMAIL="${2:-}"; shift 2 ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Unknown arg: $1" >&2; usage; exit 1 ;;
  esac
done

log() { echo "[TLS-RENEW] $*"; }
fail() { echo "[TLS-RENEW FAIL] $*" >&2; EXIT_CODE=1; return 1; }

nginx_is_running() {
  docker compose ps --status running --services 2>/dev/null | grep -qx nginx
}

nginx_container_exists() {
  docker compose ps -a --services 2>/dev/null | grep -qx nginx
}

restore_nginx() {
  local rc=$?
  [ "$RESTORE_ATTEMPTED" = "true" ] && exit "$rc"
  RESTORE_ATTEMPTED="true"
  set +e
  tls_cleanup_tmp "$DST_DIR"
  if [ "$NGINX_WAS_RUNNING" = "true" ]; then
    if [ "$NGINX_RESTORED" = "true" ] && nginx_is_running; then
      log "nginx already restored"
      exit "$rc"
    fi
    log "Restoring nginx to running state"
    if [ "$NGINX_CONTAINER_EXISTS" = "true" ]; then
      docker compose start nginx >/dev/null 2>&1
      start_rc=$?
    else
      echo "[TLS-RENEW FAIL] nginx was marked running but container did not exist; refusing to run docker compose up" >&2
      start_rc=1
    fi
    if [ $start_rc -ne 0 ]; then
      echo "[TLS-RENEW FAIL] nginx failed to restart" >&2
      rc=1
    else
      sleep 3
      if ! nginx_is_running; then
        echo "[TLS-RENEW FAIL] nginx not running after restore attempt" >&2
        rc=1
      else
        docker compose exec -T nginx nginx -t >/dev/null 2>&1 || rc=1
        docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 || rc=1
        if [ "$rc" -eq 0 ]; then log "nginx restored"; else echo "[TLS-RENEW FAIL] nginx reload/config check failed during restore" >&2; fi
      fi
    fi
  else
    log "nginx was not running before renewal; leaving it stopped"
  fi
  exit "$rc"
}

trap restore_nginx EXIT INT TERM

tls_require_cmd docker
docker compose version >/dev/null 2>&1 || fail "docker compose v2 not available"
tls_require_cmd certbot
tls_require_cmd openssl

if nginx_container_exists; then NGINX_CONTAINER_EXISTS="true"; fi
if nginx_is_running; then NGINX_WAS_RUNNING="true"; fi
log "nginx running before renewal: $NGINX_WAS_RUNNING"

# Stop nginx only if required for standalone challenge
if [ "$NGINX_WAS_RUNNING" = "true" ]; then
  log "Stopping nginx for standalone certbot challenge"
  docker compose stop nginx || fail "failed to stop nginx"
  sleep 2
fi

# Run certbot renew
RENEW_ARGS=(renew --standalone --non-interactive --cert-name "$CERT_NAME")
if [ "$DRY_RUN" = "true" ]; then
  RENEW_ARGS+=(--dry-run)
fi

log "Running certbot ${RENEW_ARGS[*]}"
if ! certbot "${RENEW_ARGS[@]}"; then
  fail "certbot renew failed; existing certificates preserved"
fi
ok "certbot renew completed"

# On dry-run, do not install files
if [ "$DRY_RUN" = "true" ]; then
  log "Dry-run complete; no certificate files installed"
  exit 0
fi

# Validate renewed/existing LE certs before installing
[ -s "$LE_DIR/fullchain.pem" ] || fail "missing $LE_DIR/fullchain.pem after renew"
[ -s "$LE_DIR/privkey.pem" ] || fail "missing $LE_DIR/privkey.pem after renew"

tls_validate_cert_files "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" || fail "renewed certificate validation failed; preserving existing nginx/ssl certs"
tls_validate_sans "$LE_DIR/fullchain.pem" "${REQUIRED_SANS[@]}" || fail "renewed certificate SAN validation failed; preserving existing nginx/ssl certs"

# Atomic install - preserves existing on failure because tmp validated first
tls_atomic_install "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" "$DST_DIR" || fail "atomic certificate install failed; preserving existing nginx/ssl certs"
tls_cleanup_tmp "$DST_DIR"

# Reload nginx only after valid files installed
if [ "$NGINX_WAS_RUNNING" = "true" ]; then
  log "Starting/reloading nginx with renewed certificates"
  docker compose start nginx || fail "nginx failed to start after certificate install"
  sleep 3
  nginx_is_running || fail "nginx not running after certificate install"
  docker compose exec -T nginx nginx -t >/dev/null 2>&1 || fail "nginx config test failed after certificate install"
  docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 || fail "nginx reload failed after certificate install"
  NGINX_RESTORED="true"
  ok "nginx reloaded with validated certificates"
fi

log "TLS renewal complete"