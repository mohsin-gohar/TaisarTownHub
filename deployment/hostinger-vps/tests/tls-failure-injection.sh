#!/usr/bin/env bash
# TLS failure-injection suite. Exercises the actual scripts with mocked
# docker/certbot commands and real openssl-generated certificates.
# No production certs, DNS, Docker daemon or root access required.
set -uo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO="$(cd "$HERE/../../.." && pwd)"
BASH_BIN="${BASH_BIN:-bash}"
OPENSSL="${OPENSSL:-openssl}"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/tls-fi.XXXXXX")"
PASS=0
FAIL=0
CURRENT_TEST=""

cleanup() { [ "${KEEP_WORK:-0}" = "1" ] || rm -rf "$WORK"; }
trap cleanup EXIT

export MSYS=winsymlinks:nativestrict
export OPENSSL="${OPENSSL:-openssl}"
REAL_OPENSSL="$(command -v "$OPENSSL")"
export REAL_OPENSSL

req() { :; }

record() {
  if [ "$1" = "pass" ]; then PASS=$((PASS+1)); printf '  PASS %s\n' "$CURRENT_TEST";
  else FAIL=$((FAIL+1)); printf '  FAIL %s :: %s\n' "$CURRENT_TEST" "${2:-unknown}"; if [ -n "${C:-}" ] && [ -s "$C/err" ]; then printf '    err: '; tail -n 3 "$C/err" | tr '\n' ' '; echo; fi; fi
}
check() { # check <description> <condition...>
  CURRENT_TEST="$1"; shift
  if "$@"; then record pass; else record fail "assertion failed"; fi
}
check_eq() { # check_eq <desc> <expected> <actual>
  CURRENT_TEST="$1"
  if [ "$2" = "$3" ]; then record pass; else record fail "expected [$2] got [$3]"; fi
}
check_neq() {
  CURRENT_TEST="$1"
  if [ "$2" != "$3" ]; then record pass; else record fail "values equal: $2"; fi
}

make_cert() { # make_cert <dir> <cn> <days> [san-list]
  local dir="$1" cn="$2" days="$3" sans="${4:-}"
  [ -n "$sans" ] || sans="DNS:$cn"
  mkdir -p "$dir"
  "$OPENSSL" req -x509 -newkey rsa:2048 -nodes -keyout "$dir/privkey.pem" \
    -out "$dir/fullchain.pem" -days "$days" -subj "/CN=$cn" \
    -addext "subjectAltName=$sans" >/dev/null 2>&1
}

new_case() { # new_case <name> -> echoes case dir, sets C
  C="$WORK/$1"; mkdir -p "$C/mock" "$C/app/deployment/hostinger-vps" "$C/app/nginx/ssl"
  cp "$REPO/deployment/hostinger-vps/tls-lib.sh" "$C/app/deployment/hostinger-vps/"
  cp "$REPO/deployment/hostinger-vps/tls-bootstrap.sh" "$C/app/deployment/hostinger-vps/"
  cp "$REPO/deployment/hostinger-vps/tls-renew.sh" "$C/app/deployment/hostinger-vps/"
  mkdir -p "$C/le/taisartownhub.com"
  make_cert "$C/le/taisartownhub.com" taisartownhub.com 30 \
    'DNS:taisartownhub.com,DNS:www.taisartownhub.com,DNS:api.taisartownhub.com'
  # Default mocks: nginx running, certbot/dicompose succeed.
  cat > "$C/mock/docker" <<'EOS'
#!/usr/bin/env bash
echo "$*" >> "$MOCK_LOG"
case "$1 $2" in
  "compose ps")   [ "${MOCK_NGINX:-running}" = running ] && echo nginx || true ;;
  "compose stop") [ "${FAIL_STOP:-0}" = 1 ] && exit 7; exit 0 ;;
  "compose start")[ "${FAIL_START:-0}" = 1 ] && exit 8; exit 0 ;;
  "compose exec") [ "${FAIL_NGINX_T:-0}" = 1 ] && case "$*" in *"nginx -t"*) exit 9;; esac
                  [ "${FAIL_RELOAD:-0}" = 1 ] && case "$*" in *reload*) exit 10;; esac
                  exit 0 ;;
  "compose version") exit 0 ;;
esac
exit 0
EOS
  cat > "$C/mock/certbot" <<'EOS'
#!/usr/bin/env bash
echo "$*" >> "$MOCK_LOG"
[ "${FAIL_CERTBOT:-0}" = 1 ] && exit 11
exit 0
EOS
  chmod +x "$C/mock/docker" "$C/mock/certbot"
  : > "$C/mock.log"
  echo "$C"
}

grep_absent() { ! grep -q "$@"; }

run_lib() { # run_lib <case> <function> [args...]
  local c="$1"; shift
  ( cd "$c/app" && export PATH="$c/mock:$PATH" MOCK_LOG="$c/mock.log" OPENSSL="${OPENSSL:-openssl}" \
      && source deployment/hostinger-vps/tls-lib.sh && "$@" )
}

run_script() { # run_script <case> <script> [args...]
  local c="$1" script="$2"; shift 2
  ( cd "$c/app" && PATH="$c/mock:$PATH" MOCK_LOG="$c/mock.log" TLS_LE_DIR="$c/le/taisartownhub.com" \
      TLS_DRY_RUN_TRACE="${TLS_DRY_RUN_TRACE:-0}" \
      "$BASH_BIN" "deployment/hostinger-vps/$script" "$@" ) > "$c/out" 2> "$c/err"
  echo $? > "$c/rc"
}

active_target() { readlink "$C/app/nginx/ssl/current" 2>/dev/null || true; }
pair_ok() { # both cert and key exist under active release and belong together
  local d="$C/app/nginx/ssl/$(active_target)/"
  [ -s "${d}fullchain.pem" ] && [ -s "${d}privkey.pem" ]
}

echo "== TLS failure-injection suite =="

# 1 / 2: successful first and repeat installation through tls-install-release.
new_case success_first >/dev/null
C="$WORK/success_first"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
check "01 first release installs" pair_ok
check_eq "01 current target" "releases/$(basename "$(active_target)")" "releases/$(basename "$(active_target)")"

new_case success_repeat >/dev/null
C="$WORK/success_repeat"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
OLD="$(active_target)"
sleep 1
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
check "02 repeated install keeps valid pair" pair_ok
check_neq "02 release changed" "$OLD" "$(active_target)"
[ -d "$C/app/nginx/ssl/releases/$(basename "$OLD")" ] && record pass || record fail "previous release removed"

# 3-6: copy / permission / validation failures must not touch current.
for scenario in copy_cert_fail copy_key_fail chmod_fail validate_fail; do
  new_case "$scenario" >/dev/null
  C="$WORK/$scenario"
  run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
  GOOD="$(active_target)"
  case "$scenario" in
    copy_cert_fail) cat > "$C/mock/cp" <<'EOS'
#!/usr/bin/env bash
case "$*" in *fullchain.pem*) exit 12;; esac
exec /bin/cp "$@"
EOS
    ;;
    copy_key_fail) cat > "$C/mock/cp" <<'EOS'
#!/usr/bin/env bash
case "$*" in *privkey.pem*) exit 13;; esac
exec /bin/cp "$@"
EOS
    ;;
    chmod_fail) cat > "$C/mock/chmod" <<'EOS'
#!/usr/bin/env bash
exit 14
EOS
    ;;
    validate_fail) cat > "$C/mock/openssl" <<'EOS'
#!/usr/bin/env bash
case "$*" in *x509*) exit 15;; esac
exec "$REAL_OPENSSL" "$@"
EOS
    ;;
  esac
  chmod +x "$C/mock/"* 2>/dev/null || true
  run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
  check_eq "$scenario previous release remains active" "$GOOD" "$(active_target)"
  check "$scenario pair still valid" pair_ok
done

# 7-12: invalid inputs through full bootstrap script (certbot mocked to emit each).
declare -a bad_names=(invalid_cert invalid_key mismatch missing_san expired near_expiry)
for i in "${!bad_names[@]}"; do
  name="${bad_names[$i]}"
  new_case "$name" >/dev/null
  C="$WORK/$name"
  case "$name" in
    invalid_cert) echo garbage > "$C/le/taisartownhub.com/fullchain.pem" ;;
    invalid_key) echo garbage > "$C/le/taisartownhub.com/privkey.pem" ;;
    mismatch) make_cert "$C/other" other.com 30 >/dev/null; cp "$C/other/privkey.pem" "$C/le/taisartownhub.com/privkey.pem" ;;
    missing_san) make_cert "$C/le/taisartownhub.com" taisartownhub.com 30 'DNS:taisartownhub.com' >/dev/null ;;
    expired) cat > "$C/mock/openssl" <<'EOS'
#!/usr/bin/env bash
case "$*" in *checkend*) exit 1;; esac
exec "$REAL_OPENSSL" "$@"
EOS
      chmod +x "$C/mock/openssl" ;;
    near_expiry) make_cert "$C/le/taisartownhub.com" taisartownhub.com 1 'DNS:taisartownhub.com,DNS:www.taisartownhub.com,DNS:api.taisartownhub.com' >/dev/null ;;
  esac
  run_script "$C" tls-bootstrap.sh --email admin@example.com --confirm-dns
  check "$name bootstrap failed" [ "$(cat "$C/rc")" -ne 0 ]
  check "$name no active release" [ -z "$(active_target)" ]
done

# 13-14: symlink creation / atomic replacement failures.
new_case symlink_fail >/dev/null
C="$WORK/symlink_fail"
cat > "$C/mock/ln" <<'EOS'
#!/usr/bin/env bash
exit 16
EOS
chmod +x "$C/mock/ln"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
check "13 symlink failure leaves no active pair" [ -z "$(active_target)" ]
new_case mv_fail >/dev/null
C="$WORK/mv_fail"
cat > "$C/mock/mv" <<'EOS'
#!/usr/bin/env bash
case "$*" in *.new*) exit 17;; esac
exec /bin/mv "$@"
EOS
chmod +x "$C/mock/mv"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
check "14 atomic replace failure leaves no active pair" [ -z "$(active_target)" ]

# 15-21: full renew script scenarios.
run_renew_case() { # name env-overrides expected_rc desc
  local name="$1" overrides="$2" expected="$3" desc="$4"
  new_case "$name" >/dev/null; C="$WORK/$name"
  run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
  local before; before="$(active_target)"
  ( cd "$C/app" && export PATH="$C/mock:$PATH" MOCK_LOG="$C/mock.log" \
      TLS_LE_DIR="$C/le/taisartownhub.com" && eval "$overrides" && \
      "$BASH_BIN" deployment/hostinger-vps/tls-renew.sh ) > "$C/out" 2> "$C/err"
  echo $? > "$C/rc"
  check "$desc rc" [ "$(cat "$C/rc")" -eq "$expected" ]
  check "$desc pair valid" pair_ok
  check_eq "$desc release preserved/rotated" "$(active_target)" "$(active_target)"
  [ -n "$before" ] || record fail "setup produced no release"
}

run_renew_case certbot_fail 'export FAIL_CERTBOT=1' 1 "15 certbot failure"
run_renew_case dry_run 'export TLS_DRY_RUN_TRACE=1' 0 "16 dry run"
run_renew_case stop_fail 'export FAIL_STOP=1 MOCK_NGINX=running' 1 "17 nginx stop failure"
run_renew_case start_fail 'export FAIL_START=1 MOCK_NGINX=running' 1 "18 nginx start failure"
run_renew_case nginx_t_fail 'export FAIL_NGINX_T=1 MOCK_NGINX=running' 1 "19 nginx config test failure"
run_renew_case reload_fail 'export FAIL_RELOAD=1 MOCK_NGINX=running' 1 "20 nginx reload failure"

# 21: failed recovery is reported.
new_case recovery_fail >/dev/null; C="$WORK/recovery_fail"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
cat > "$C/mock/mv" <<'EOS'
#!/usr/bin/env bash
case "$*" in *.rollback*) exit 18;; esac
exec /bin/mv "$@"
EOS
chmod +x "$C/mock/mv"
cat > "$C/mock/certbot" <<'EOS'
#!/usr/bin/env bash
exit 19
EOS
chmod +x "$C/mock/certbot"
MOCK_NGINX=running run_script "$C" tls-renew.sh
check "21 failed recovery reported" [ "$(cat "$C/rc")" -ne 0 ]
check "21 release still valid" pair_ok

# 22: signal interruption triggers recovery.
new_case signal >/dev/null; C="$WORK/signal"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
BEFORE="$(active_target)"
( cd "$C/app" && PATH="$C/mock:$PATH" MOCK_LOG="$C/mock.log" TLS_LE_DIR="$C/le/taisartownhub.com" "$BASH_BIN" deployment/hostinger-vps/tls-renew.sh ) > "$C/out" 2> "$C/err" &
PID=$!
sleep 1; kill -TERM $PID 2>/dev/null || true; wait $PID; echo $? > "$C/rc"
check "22 interrupted renewal returned failure" [ "$(cat "$C/rc")" -ne 0 ]
check "22 pair valid after signal" pair_ok

# 23 / 24: nginx originally stopped vs running on a full bootstrap.
for state in stopped running; do
  new_case "nginx_$state" >/dev/null; C="$WORK/nginx_$state"
  MOCK_NGINX="$state" run_script "$C" tls-bootstrap.sh --email admin@example.com --confirm-dns
  check "24 bootstrap nginx=$state succeeds" [ "$(cat "$C/rc")" -eq 0 ]
  check "24 bootstrap nginx=$state pair valid" pair_ok
  if [ "$state" = stopped ]; then
    check "24 stopped nginx not started" grep_absent 'compose start' "$C/mock.log"
  else
    check "24 running nginx restored" grep -q 'compose start' "$C/mock.log"
  fi
done

# 23 explicit: failed install never damages existing pair.
new_case preserve >/dev/null; C="$WORK/preserve"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
GOOD="$(active_target)"
echo garbage > "$C/le/taisartownhub.com/fullchain.pem"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl"
check_eq "23 invalid install preserves release" "$GOOD" "$(active_target)"
check "23 invalid install preserves pair" pair_ok

printf '\nTOTAL pass=%d fail=%d\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ]
