#!/usr/bin/env bash
set -uo pipefail

# Reliable TLS renewal for the TaisarTownHub Compose stack.
# certbot standalone needs port 80, so nginx is stopped only when it was
# originally running and is restored on success, dry-run success, failure,
# INT or TERM. Never runs migrations or a full application deployment.
# --dry-run validates the renewal flow without replacing live certificates.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

# shellcheck source=deployment/hostinger-vps/tls-lib.sh
source "$ROOT_DIR/deployment/hostinger-vps/tls-lib.sh"

DRY_RUN="false"
CERT_NAME="taisartownhub.com"
LE_DIR="${TLS_LE_DIR:-/etc/letsencrypt/live/${CERT_NAME}}"
DST_DIR="$ROOT_DIR/nginx/ssl"
REQUIRED_SANS=(taisartownhub.com www.taisartownhub.com api.taisartownhub.com)
NGINX_SETTLE_SECONDS="${TLS_NGINX_SETTLE_SECONDS:-3}"

NGINX_WAS_RUNNING="false"
NGINX_CONTAINER_EXISTS="false"
NGINX_STOPPED_BY_US="false"
CERT_SWITCHED="false"
PREVIOUS_RELEASE=""
RECOVERY_DONE="false"
EXIT_CODE=0

usage() {
  cat <<EOF
Usage: $0 [--dry-run]
Renews certificates via certbot standalone and restores nginx on exit.
--dry-run never replaces or modifies live certificate files.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --dry-run) DRY_RUN="true"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "[TLS-RENEW FAIL] unknown argument: $1" >&2; usage; exit 2 ;;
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

# Restore nginx only when this script stopped an originally-running nginx.
# NGINX_STOPPED_BY_US stays true until start, running-state check, config test
# and reload ALL succeed, so a later failure always retries recovery.
restore_nginx_original_state() {
  [ "$NGINX_WAS_RUNNING" = "true" ] || return 0
  [ "$NGINX_STOPPED_BY_US" = "true" ] || return 0

  if [ "$NGINX_CONTAINER_EXISTS" != "true" ]; then
    echo "[TLS-RENEW FAIL] nginx container missing; refusing docker compose up" >&2
    return 1
  fi

  log "Restoring nginx to its original running state"
  docker compose start nginx >/dev/null 2>&1 \
    || { echo "[TLS-RENEW FAIL] nginx restart failed" >&2; return 1; }
  sleep "$NGINX_SETTLE_SECONDS"
  nginx_is_running \
    || { echo "[TLS-RENEW FAIL] nginx not running after restart" >&2; return 1; }
  docker compose exec -T nginx nginx -t >/dev/null 2>&1 \
    || { echo "[TLS-RENEW FAIL] nginx config test failed during restore" >&2; return 1; }
  docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 \
    || { echo "[TLS-RENEW FAIL] nginx reload failed during restore" >&2; return 1; }

  NGINX_STOPPED_BY_US="false"
  log "nginx restored and reloaded"
  return 0
}

recover() {
  local rc=${1:-$EXIT_CODE}
  [ "$RECOVERY_DONE" = "true" ] && exit "$rc"
  RECOVERY_DONE="true"
  trap - EXIT INT TERM
  set +e

  tls_cleanup_staging "$DST_DIR"

  # Never roll back a successful renewal. On any failure after the atomic
  # switch, restore the previous release (or remove `current` on first install).
  if [ "$rc" -ne 0 ] && [ "$CERT_SWITCHED" = "true" ]; then
    log "Rolling back certificate release after failure"
    tls_restore_release "$DST_DIR" "$PREVIOUS_RELEASE" \
      || { echo "[TLS-RENEW FAIL] certificate rollback failed" >&2; rc=1; }
  fi
  tls_cleanup_staging "$DST_DIR"

  # Always restore nginx if this script stopped it — including dry-run success.
  if [ "$NGINX_STOPPED_BY_US" = "true" ] && [ "$NGINX_WAS_RUNNING" = "true" ]; then
    restore_nginx_original_state || rc=1
  elif [ "$NGINX_WAS_RUNNING" = "false" ]; then
    log "nginx was not running originally; leaving it stopped"
  fi

  exit "$rc"
}

on_exit() { recover "$?"; }
on_signal() { recover 130; }
trap on_exit EXIT
trap on_signal INT TERM

tls_require_cmd docker || exit 2
docker compose version >/dev/null 2>&1 || fail "docker compose v2 unavailable" || exit 2
tls_require_cmd certbot || exit 2
tls_require_cmd openssl || exit 2

if nginx_container_exists; then NGINX_CONTAINER_EXISTS="true"; fi
if nginx_is_running; then NGINX_WAS_RUNNING="true"; fi
log "nginx running before renewal: $NGINX_WAS_RUNNING"

if [ "$NGINX_WAS_RUNNING" = "true" ]; then
  log "Stopping nginx for standalone challenge"
  docker compose stop nginx >/dev/null 2>&1 || fail "failed to stop nginx" || exit 1
  NGINX_STOPPED_BY_US="true"
  sleep "$NGINX_SETTLE_SECONDS"
fi

RENEW_ARGS=(renew --standalone --non-interactive --cert-name "$CERT_NAME")
[ "$DRY_RUN" = "true" ] && RENEW_ARGS+=(--dry-run)
log "Running certbot ${RENEW_ARGS[*]}"
certbot "${RENEW_ARGS[@]}" || fail "certbot renew failed; existing certificate preserved" || exit 1
tls_ok "certbot renew completed"

if [ "$DRY_RUN" = "true" ]; then
  log "Dry-run complete; no certificate files installed"
  restore_nginx_original_state || { fail "nginx recovery after dry-run failed"; exit 1; }
  tls_cleanup_staging "$DST_DIR"
  tls_ok "TLS dry-run complete; nginx original state restored"
  exit 0
fi

[ -s "$LE_DIR/fullchain.pem" ] || fail "missing $LE_DIR/fullchain.pem after renew" || exit 1
[ -s "$LE_DIR/privkey.pem" ] || fail "missing $LE_DIR/privkey.pem after renew" || exit 1

tls_validate_cert_files "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" \
  || fail "renewed certificate validation failed; preserving current release" || exit 1
tls_validate_sans "$LE_DIR/fullchain.pem" "${REQUIRED_SANS[@]}" \
  || fail "renewed certificate SAN validation failed; preserving current release" || exit 1

PREVIOUS_RELEASE="$(tls_current_release "$DST_DIR" || true)"
if ! tls_install_release "$LE_DIR/fullchain.pem" "$LE_DIR/privkey.pem" "$DST_DIR"; then
  # tls_install_release records TLS_LAST_RELEASE immediately AFTER the atomic
  # switch. A later failure (for example `sync`) must still roll back.
  if [ -n "$TLS_LAST_RELEASE" ]; then CERT_SWITCHED="true"; fi
  fail "certificate release installation failed; preserving current release"
  exit 1
fi
CERT_SWITCHED="true"

if ! restore_nginx_original_state; then
  fail "nginx failed to start/test/reload after certificate install"
  exit 1
fi

tls_cleanup_staging "$DST_DIR"
tls_ok "TLS renewal complete (release: ${TLS_LAST_RELEASE:-none})"
exit 0
