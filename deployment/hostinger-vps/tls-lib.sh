#!/usr/bin/env bash
# Shared TLS helpers. Sourced by tls-bootstrap.sh / tls-renew.sh.

tls_fail() { echo "[TLS FAIL] $*" >&2; return 1; }
tls_ok() { echo "[TLS OK] $*"; }

tls_require_cmd() {
  command -v "$1" >/dev/null 2>&1 || tls_fail "required command missing: $1"
}

tls_validate_cert_files() {
  local fullchain="$1" privkey="$2"
  [ -s "$fullchain" ] || tls_fail "certificate missing or empty: $fullchain"
  [ -s "$privkey" ] || tls_fail "private key missing or empty: $privkey"

  openssl x509 -in "$fullchain" -noout >/dev/null 2>&1 || tls_fail "invalid certificate: $fullchain"
  openssl pkey -in "$privkey" -noout >/dev/null 2>&1 || tls_fail "invalid private key: $privkey"

  local cert_pub key_pub
  cert_pub=$(openssl x509 -in "$fullchain" -noout -pubkey 2>/dev/null | openssl pkey -pubin -outform PEM 2>/dev/null) || tls_fail "unable to read certificate public key"
  key_pub=$(openssl pkey -in "$privkey" -pubout -outform PEM 2>/dev/null) || tls_fail "unable to read private key public key"
  [ "$cert_pub" = "$key_pub" ] || tls_fail "certificate/private key mismatch"

  openssl x509 -in "$fullchain" -noout -checkend 86400 >/dev/null 2>&1 || tls_fail "certificate expired or expiring within 24h"
  tls_ok "certificate/key validated"
}

tls_validate_sans() {
  local fullchain="$1"
  shift
  local sans
  sans=$(openssl x509 -in "$fullchain" -noout -ext subjectAltName 2>/dev/null || true)
  [ -n "$sans" ] || tls_fail "certificate has no SAN extension"
  for host in "$@"; do
    echo "$sans" | grep -Eq "DNS:${host}(,|$|[[:space:]])" || tls_fail "certificate missing required SAN: $host"
  done
  tls_ok "certificate SANs include required domains"
}

tls_atomic_install() {
  local src_fullchain="$1" src_privkey="$2" dst_dir="$3"
  local dst_full="$dst_dir/fullchain.pem" dst_key="$dst_dir/privkey.pem"
  local tmp_full="$dst_dir/.fullchain.pem.tmp.$$" tmp_key="$dst_dir/.privkey.pem.tmp.$$"

  mkdir -p "$dst_dir"
  chmod 700 "$dst_dir"

  cp "$src_fullchain" "$tmp_full"
  cp "$src_privkey" "$tmp_key"
  chmod 644 "$tmp_full"
  chmod 600 "$tmp_key"

  # Validate temp files before replacing live ones
  tls_validate_cert_files "$tmp_full" "$tmp_key"
  tls_validate_sans "$tmp_full" taisartownhub.com www.taisartownhub.com api.taisartownhub.com

  mv -f "$tmp_full" "$dst_full"
  mv -f "$tmp_key" "$dst_key"
  sync || true
  tls_ok "TLS files installed atomically to $dst_dir"
}

tls_cleanup_tmp() {
  local dst_dir="$1"
  rm -f "$dst_dir"/.fullchain.pem.tmp.* "$dst_dir"/.privkey.pem.tmp.* 2>/dev/null || true
}