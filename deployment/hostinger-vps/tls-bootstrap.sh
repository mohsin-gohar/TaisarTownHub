#!/usr/bin/env bash
set -euo pipefail

# Bootstrap Let's Encrypt TLS certs for TaisarTownHub VPS.
# Requires DNS A records to point to this VPS BEFORE running.
# Does NOT change DNS. Does NOT disable HTTPS verification.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

EMAIL=""
CONFIRM_DNS="false"

usage() {
  cat <<EOF
Usage: $0 --email <admin@example.com> --confirm-dns

Prerequisites:
  - DNS A records for taisartownhub.com and api.taisartownhub.com point to this VPS IP.
  - Ports 80/443 reachable from internet for HTTP-01 challenge.
  - certbot installed (snap or apt package).

This script:
  - verifies DNS confirmation flag
  - obtains/renews certs with certbot standalone
  - copies certs to nginx/ssl/fullchain.pem and nginx/ssl/privkey.pem
  - sets safe permissions
  - reloads nginx container if running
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

fail() { echo "[TLS FAIL] $*" >&2; exit 1; }
ok() { echo "[TLS OK] $*"; }

[ -n "$EMAIL" ] || fail "--email is required"
[ "$CONFIRM_DNS" = "true" ] || fail "DNS not confirmed. Add --confirm-dns only after A records for taisartownhub.com and api.taisartownhub.com point to this VPS."
command -v certbot >/dev/null 2>&1 || fail "certbot not installed"

mkdir -p nginx/ssl
chmod 700 nginx/ssl

# Stop nginx container if running to free port 80 for standalone challenge
if docker compose ps --status running --services 2>/dev/null | grep -qx nginx; then
  echo "[TLS] Stopping nginx container for standalone certbot challenge"
  docker compose stop nginx
fi

certbot certonly --standalone --non-interactive --agree-tos --email "$EMAIL" \
  -d taisartownhub.com -d www.taisartownhub.com -d api.taisartownhub.com

LE_DIR="/etc/letsencrypt/live/taisartownhub.com"
[ -s "$LE_DIR/fullchain.pem" ] || fail "certbot did not produce fullchain.pem"
[ -s "$LE_DIR/privkey.pem" ] || fail "certbot did not produce privkey.pem"

cp "$LE_DIR/fullchain.pem" nginx/ssl/fullchain.pem
cp "$LE_DIR/privkey.pem" nginx/ssl/privkey.pem
chmod 644 nginx/ssl/fullchain.pem
chmod 600 nginx/ssl/privkey.pem

ok "Certificates installed to nginx/ssl/"

# Reload nginx if container exists
if docker compose ps -a --services 2>/dev/null | grep -qx nginx; then
  docker compose up -d nginx >/dev/null 2>&1 || true
  docker compose exec -T nginx nginx -s reload >/dev/null 2>&1 || true
fi

echo "[TLS] Renewal: certbot renew --deploy-hook 'cp /etc/letsencrypt/live/taisartownhub.com/fullchain.pem /opt/taisartownhub/nginx/ssl/fullchain.pem && cp /etc/letsencrypt/live/taisartownhub.com/privkey.pem /opt/taisartownhub/nginx/ssl/privkey.pem && chmod 644 /opt/taisartownhub/nginx/ssl/fullchain.pem && chmod 600 /opt/taisartownhub/nginx/ssl/privkey.pem && cd /opt/taisartownhub && docker compose exec -T nginx nginx -s reload'"
ok "TLS bootstrap complete"