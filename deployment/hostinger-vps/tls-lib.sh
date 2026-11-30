#!/usr/bin/env bash
# Shared TLS helpers for tls-bootstrap.sh / tls-renew.sh.
#
# Certificate pair installation is transactional:
#   nginx/ssl/releases/<release-id>/fullchain.pem
#   nginx/ssl/releases/<release-id>/privkey.pem
#   nginx/ssl/current -> releases/<release-id>   (ONE atomic symlink switch)
#
# The previous release is never deleted here, so a failed switch or a failed
# nginx start can be rolled back by pointing `current` back at it.
# Every critical operation is checked explicitly. No `set -e` assumption and
# no `|| true` on anything that affects correctness.

TLS_LAST_RELEASE=""
TLS_LAST_PREVIOUS=""

tls_fail() { echo "[TLS FAIL] $*" >&2; return 1; }
tls_ok() { echo "[TLS OK] $*"; }

tls_require_cmd() {
  command -v "$1" >/dev/null 2>&1 || { tls_fail "required command missing: $1"; return 1; }
}

tls_mkdir() {
  local dir="$1"
  mkdir -p "$dir" || { tls_fail "mkdir failed: $dir"; return 1; }
  [ -d "$dir" ] || { tls_fail "mkdir did not produce a directory: $dir"; return 1; }
}

tls_copy() {
  local src="$1" dst="$2"
  [ -s "$src" ] || { tls_fail "source file missing or empty: $src"; return 1; }
  cp -- "$src" "$dst" || { tls_fail "copy failed: $src -> $dst"; return 1; }
  [ -s "$dst" ] || { tls_fail "copied file is empty: $dst"; return 1; }
}

tls_chmod() {
  local mode="$1" path="$2"
  chmod "$mode" "$path" || { tls_fail "chmod $mode failed: $path"; return 1; }
}

tls_symlink() {
  local target="$1" link_path="$2"
  ln -s -- "$target" "$link_path" || { tls_fail "symlink creation failed: $link_path -> $target"; return 1; }
  [ -L "$link_path" ] || { tls_fail "symlink check failed: $link_path"; return 1; }
}

tls_replace_symlink_atomic() {
  # Same-filesystem rename: the switch is ONE operation.
  local new_link="$1" final_link="$2"
  [ -L "$new_link" ] || { tls_fail "not a symlink: $new_link"; return 1; }
  if [ -e "$final_link" ] && [ ! -L "$final_link" ]; then
    tls_fail "refusing to replace a real directory/file with symlink: $final_link"
    return 1
  fi
  mv -Tf -- "$new_link" "$final_link" || { tls_fail "atomic symlink replacement failed: $final_link"; return 1; }
  [ -L "$final_link" ] || { tls_fail "symlink verification failed after switch: $final_link"; return 1; }
}

tls_validate_cert_files() {
  local fullchain="$1" privkey="$2" cert_pub key_pub
  [ -s "$fullchain" ] || { tls_fail "certificate missing or empty: $fullchain"; return 1; }
  [ -s "$privkey" ] || { tls_fail "private key missing or empty: $privkey"; return 1; }
  openssl x509 -in "$fullchain" -noout >/dev/null 2>&1 \
    || { tls_fail "invalid certificate: $fullchain"; return 1; }
  openssl pkey -in "$privkey" -noout >/dev/null 2>&1 \
    || { tls_fail "invalid private key: $privkey"; return 1; }

  cert_pub=$(openssl x509 -in "$fullchain" -noout -pubkey 2>/dev/null | openssl pkey -pubin -outform PEM 2>/dev/null) \
    || { tls_fail "unable to read certificate public key"; return 1; }
  key_pub=$(openssl pkey -in "$privkey" -pubout -outform PEM 2>/dev/null) \
    || { tls_fail "unable to read private key public key"; return 1; }
  [ "$cert_pub" = "$key_pub" ] || { tls_fail "certificate/private key mismatch"; return 1; }
  openssl x509 -in "$fullchain" -noout -checkend 604800 >/dev/null 2>&1 \
    || { tls_fail "certificate expired or expiring within 7 days"; return 1; }
  tls_ok "certificate/key validated"
}

tls_validate_sans() {
  local fullchain="$1" sans host
  shift
  sans=$(openssl x509 -in "$fullchain" -noout -ext subjectAltName 2>/dev/null) \
    || { tls_fail "unable to read certificate SAN extension"; return 1; }
  [ -n "$sans" ] || { tls_fail "certificate has no SAN extension"; return 1; }
  for host in "$@"; do
    printf '%s\n' "$sans" | grep -Eq "DNS:${host}(,|$|[[:space:]])" \
      || { tls_fail "certificate missing required SAN: $host"; return 1; }
  done
  tls_ok "certificate SANs include required domains"
}

tls_current_release() {
  local ssl_dir="$1"
  [ -L "$ssl_dir/current" ] || return 1
  readlink -- "$ssl_dir/current" || return 1
}

tls_cleanup_staging() {
  local ssl_dir="$1"
  find "$ssl_dir" -maxdepth 2 -name '.release.*' -type d -exec rm -rf -- {} + 2>/dev/null || true
  find "$ssl_dir" -maxdepth 1 -name '.current.*.new' -type l -exec rm -f -- {} + 2>/dev/null || true
  find "$ssl_dir" -maxdepth 1 -name '.current.*.rollback' -type l -exec rm -f -- {} + 2>/dev/null || true
}

# Install a validated certificate pair as a new release and switch `current`.
tls_install_release() {
  local src_fullchain="$1" src_privkey="$2" ssl_dir="$3"
  local previous staging release_name release_dir tmp_link active

  previous=$(tls_current_release "$ssl_dir" || true)
  TLS_LAST_PREVIOUS="$previous"
  TLS_LAST_RELEASE=""

  tls_mkdir "$ssl_dir" || return 1
  tls_mkdir "$ssl_dir/releases" || return 1
  cp -- "$src_fullchain" /dev/null 2>/dev/null \
    || { tls_fail "cannot read source certificate: $src_fullchain"; return 1; }
  cp -- "$src_privkey" /dev/null 2>/dev/null \
    || { tls_fail "cannot read source private key: $src_privkey"; return 1; }

  staging=$(mktemp -d "$ssl_dir/releases/.release.XXXXXX") \
    || { tls_fail "cannot create staging release dir under $ssl_dir/releases"; return 1; }
  tls_copy "$src_fullchain" "$staging/fullchain.pem" || { rm -rf -- "$staging"; return 1; }
  tls_copy "$src_privkey" "$staging/privkey.pem" || { rm -rf -- "$staging"; return 1; }
  tls_chmod 700 "$staging" || { rm -rf -- "$staging"; return 1; }
  tls_chmod 644 "$staging/fullchain.pem" || { rm -rf -- "$staging"; return 1; }
  tls_chmod 600 "$staging/privkey.pem" || { rm -rf -- "$staging"; return 1; }

  tls_validate_cert_files "$staging/fullchain.pem" "$staging/privkey.pem" \
    || { rm -rf -- "$staging"; return 1; }
  tls_validate_sans "$staging/fullchain.pem" \
      taisartownhub.com www.taisartownhub.com api.taisartownhub.com \
    || { rm -rf -- "$staging"; return 1; }

  release_name="release-$(date -u +%Y%m%dT%H%M%SZ)-$$-${RANDOM}"
  release_dir="$ssl_dir/releases/$release_name"
  mv -T -- "$staging" "$release_dir" \
    || { rm -rf -- "$staging"; tls_fail "cannot promote staging release to $release_dir"; return 1; }
  [ -d "$release_dir" ] || { tls_fail "release directory missing after promotion: $release_dir"; return 1; }

  tmp_link="$ssl_dir/.current.$$.new"
  tls_symlink "releases/$release_name" "$tmp_link" || { rm -rf -- "$release_dir"; return 1; }
  tls_replace_symlink_atomic "$tmp_link" "$ssl_dir/current" \
    || { rm -f -- "$tmp_link"; rm -rf -- "$release_dir"; return 1; }

  # Record the switch immediately: any later failure (verification, sync) must
  # still be rollback-recoverable by the caller.
  TLS_LAST_RELEASE="$release_name"

  active=$(tls_current_release "$ssl_dir" || true)
  if [ "$active" != "releases/$release_name" ]; then
    tls_fail "active release verification failed: expected releases/$release_name got ${active:-none}"
    return 1
  fi
  sync || { tls_fail "sync failed after certificate switch"; return 1; }
  tls_ok "installed TLS release $release_name and switched current atomically"
}

# Restore a previous release. Empty previous means "no active release".
tls_restore_release() {
  local ssl_dir="$1" previous="$2" tmp_link active
  if [ -z "$previous" ]; then
    if [ -L "$ssl_dir/current" ]; then
      rm -f -- "$ssl_dir/current" || { tls_fail "cannot remove current symlink during rollback"; return 1; }
    fi
    tls_ok "restored original state: no active certificate release"
    return 0
  fi
  tmp_link="$ssl_dir/.current.$$.rollback"
  tls_symlink "$previous" "$tmp_link" || return 1
  tls_replace_symlink_atomic "$tmp_link" "$ssl_dir/current" \
    || { rm -f -- "$tmp_link"; return 1; }
  active=$(tls_current_release "$ssl_dir" || true)
  [ "$active" = "$previous" ] || { tls_fail "rollback verification failed: expected $previous got ${active:-none}"; return 1; }
  tls_ok "restored previous TLS release: $previous"
}
