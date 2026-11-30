#!/usr/bin/env bash
# TLS failure-injection suite. Exercises the actual scripts with mocked
# docker/certbot/sync commands and real openssl-generated certificates.
# No production certs, DNS, Docker daemon or root access required.
set -uo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO="$(cd "$HERE/../../.." && pwd)"
BASH_BIN="${BASH_BIN:-bash}"
OPENSSL="${OPENSSL:-openssl}"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/tls-fi.XXXXXX")"
PASS=0
FAIL=0
SKIP=0
CURRENT_TEST=""
C=""
MODE_CHECKS=1
case "$(uname -s 2>/dev/null || echo unknown)" in
  MINGW*|MSYS*|CYGWIN*) MODE_CHECKS=0 ;;
esac

cleanup() { [ "${KEEP_WORK:-0}" = "1" ] || rm -rf "$WORK"; }
trap cleanup EXIT

export MSYS=winsymlinks:nativestrict
export OPENSSL="${OPENSSL:-openssl}"
REAL_OPENSSL="$(command -v "$OPENSSL")"
REAL_SYNC="$(command -v sync)"
export REAL_OPENSSL REAL_SYNC

record() {
  if [ "$1" = "pass" ]; then
    PASS=$((PASS+1)); printf '  PASS %s\n' "$CURRENT_TEST"
  else
    FAIL=$((FAIL+1)); printf '  FAIL %s :: %s\n' "$CURRENT_TEST" "${2:-unknown}"
    if [ -n "$C" ] && [ -s "$C/err" ]; then
      printf '    err: '; tail -n 3 "$C/err" | tr '\n' ' '; echo
    fi
  fi
}
check() { CURRENT_TEST="$1"; shift; if "$@"; then record pass; else record fail "assertion failed"; fi; }
skip() { CURRENT_TEST="$1"; SKIP=$((SKIP+1)); printf '  SKIP %s (%s)\n' "$CURRENT_TEST" "${2:-unsupported platform}"; }
check_eq() { CURRENT_TEST="$1"; if [ "$2" = "$3" ]; then record pass; else record fail "expected [$2] got [$3]"; fi; }
check_ne() { CURRENT_TEST="$1"; if [ "$2" != "$3" ]; then record pass; else record fail "values equal: $2"; fi; }

make_cert() { # make_cert <dir> <cn> <days> [san-list]
  local dir="$1" cn="$2" days="$3" sans="${4:-}"
  [ -n "$sans" ] || sans="DNS:$cn"
  mkdir -p "$dir"
  "$OPENSSL" req -x509 -newkey rsa:2048 -nodes -keyout "$dir/privkey.pem" \
    -out "$dir/fullchain.pem" -days "$days" -subj "/CN=$cn" \
    -addext "subjectAltName=$sans" >/dev/null 2>&1
}

new_case() { # new_case <name> [nginx-state]
  C="$WORK/$1"
  mkdir -p "$C/mock" "$C/app/deployment/hostinger-vps" "$C/app/nginx/ssl"
  cp "$REPO/deployment/hostinger-vps/tls-lib.sh" "$C/app/deployment/hostinger-vps/"
  cp "$REPO/deployment/hostinger-vps/tls-bootstrap.sh" "$C/app/deployment/hostinger-vps/"
  cp "$REPO/deployment/hostinger-vps/tls-renew.sh" "$C/app/deployment/hostinger-vps/"
  printf '%s\n' "${2:-running}" > "$C/nginx.state"
  mkdir -p "$C/le/taisartownhub.com"
  make_cert "$C/le/taisartownhub.com" taisartownhub.com 30 \
    'DNS:taisartownhub.com,DNS:www.taisartownhub.com,DNS:api.taisartownhub.com'

  cat > "$C/mock/docker" <<'EOS'
#!/usr/bin/env bash
echo "$*" >> "$MOCK_LOG"
state_file="$MOCK_STATE_FILE"
[ -f "$state_file" ] || printf '%s\n' "${MOCK_NGINX:-running}" > "$state_file"
case "$1 $2" in
  "compose ps")
    case "$*" in
      *"--status running"*) [ "$(cat "$state_file")" = running ] && echo nginx ;;
      *" -a "*) echo nginx ;;
      *) [ "$(cat "$state_file")" = running ] && echo nginx ;;
    esac
    ;;
  "compose stop")
    [ "${FAIL_STOP:-0}" = 1 ] && exit 7
    printf 'stopped\n' > "$state_file"
    ;;
  "compose start")
    [ "${FAIL_START:-0}" = 1 ] && exit 8
    printf 'running\n' > "$state_file"
    ;;
  "compose exec")
    case "$*" in
      *"nginx -t"*) [ "${FAIL_NGINX_T:-0}" = 1 ] && exit 9 ;;
      *"nginx -s reload"*) [ "${FAIL_RELOAD:-0}" = 1 ] && exit 10 ;;
    esac
    ;;
  "compose version") exit 0 ;;
esac
exit 0
EOS

  cat > "$C/mock/certbot" <<'EOS'
#!/usr/bin/env bash
echo "$*" >> "$MOCK_LOG"
[ "${FAIL_CERTBOT:-0}" = 1 ] && exit 11
if [ "${TRIGGER_SIGNAL:-}" = "TERM" ]; then
  kill -TERM "$PPID" 2>/dev/null || true
  sleep 1
  exit 0
fi
if [ "${TRIGGER_SIGNAL:-}" = "INT" ]; then
  kill -INT "$PPID" 2>/dev/null || true
  sleep 1
  exit 0
fi
exit 0
EOS

  chmod +x "$C/mock/docker" "$C/mock/certbot"
  : > "$C/mock.log"
  echo "$C"
}

run_lib() { # run_lib <case> <function> [args...]
  local c="$1"; shift
  ( cd "$c/app" && export PATH="$c/mock:$PATH" MOCK_LOG="$c/mock.log" \
      MOCK_STATE_FILE="$c/nginx.state" OPENSSL="${OPENSSL:-openssl}" REAL_OPENSSL REAL_SYNC \
      && source deployment/hostinger-vps/tls-lib.sh && "$@" )
}

run_script_env() { # run_script_env <case> <script> <env-assignments> [args...]
  local c="$1" script="$2" envs="$3"; shift 3
  ( cd "$c/app" && export PATH="$c/mock:$PATH" MOCK_LOG="$c/mock.log" \
      MOCK_STATE_FILE="$c/nginx.state" TLS_LE_DIR="$c/le/taisartownhub.com" \
      TLS_NGINX_SETTLE_SECONDS=0 \
      && if [ -n "$envs" ]; then export $envs; fi \
      && "$BASH_BIN" "deployment/hostinger-vps/$script" "$@" ) > "$c/out" 2> "$c/err"
  echo $? > "$c/rc"
}

active_target() { readlink "$C/app/nginx/ssl/current" 2>/dev/null || true; }
pair_ok() {
  local d="$C/app/nginx/ssl/$(active_target)/"
  [ -n "$(active_target)" ] && [ -s "${d}fullchain.pem" ] && [ -s "${d}privkey.pem" ] \
    && cert_key_match "$C/app/nginx/ssl/$(active_target)"
}
cert_key_match() {
  local dir="$1" cert_pub key_pub
  cert_pub=$(openssl x509 -in "$dir/fullchain.pem" -noout -pubkey 2>/dev/null | openssl pkey -pubin -outform PEM 2>/dev/null) || return 1
  key_pub=$(openssl pkey -in "$dir/privkey.pem" -pubout -outform PEM 2>/dev/null) || return 1
  [ -n "$cert_pub" ] && [ "$cert_pub" = "$key_pub" ]
}
release_count() { find "$C/app/nginx/ssl/releases" -mindepth 1 -maxdepth 1 -type d -name 'release-*' 2>/dev/null | wc -l | tr -d ' '; }
nginx_state() { cat "$C/nginx.state" 2>/dev/null || echo missing; }
rc_value() { cat "$C/rc" 2>/dev/null || echo 999; }

install_previous() {
  run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" \
    "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl" >/dev/null
}

check_pair() { CURRENT_TEST="$1"; if pair_ok; then record pass; else record fail "certificate/key pair invalid"; fi; }
check_rc() { CURRENT_TEST="$1"; if [ "$(rc_value)" -eq "$2" ]; then record pass; else record fail "expected rc [$2] got [$(rc_value)]"; fi; }
check_rc_nonzero() { CURRENT_TEST="$1"; if [ "$(rc_value)" -ne 0 ]; then record pass; else record fail "expected non-zero rc"; fi; }
check_target() { CURRENT_TEST="$1"; if [ "$(active_target)" = "$2" ]; then record pass; else record fail "expected target [$2] got [$(active_target)]"; fi; }
check_no_target() { CURRENT_TEST="$1"; if [ -z "$(active_target)" ]; then record pass; else record fail "expected no current release"; fi; }
check_state() { CURRENT_TEST="$1"; if [ "$(nginx_state)" = "$2" ]; then record pass; else record fail "expected nginx [$2] got [$(nginx_state)]"; fi; }
check_log() { CURRENT_TEST="$1"; if grep -q "$2" "$C/mock.log" 2>/dev/null; then record pass; else record fail "mock log missing [$2]"; fi; }
check_log_absent() { CURRENT_TEST="$1"; if ! grep -q "$2" "$C/mock.log" 2>/dev/null; then record pass; else record fail "mock log unexpectedly contains [$2]"; fi; }

echo "== TLS failure-injection suite =="

# ---------------------------------------------------------------------------
# 1-2: successful first and repeated installation through tls_install_release.
# ---------------------------------------------------------------------------
new_case success_first >/dev/null
install_previous; INSTALL_RC=$?
check "01 first release install rc" [ "$INSTALL_RC" -eq 0 ]
check_pair "01 first release pair valid"
if [ "$MODE_CHECKS" = "1" ]; then
  check "01 release directory mode 700" [ "$(stat -c '%a' "$C/app/nginx/ssl/$(active_target)")" = "700" ]
  check "01 private key mode 600" [ "$(stat -c '%a' "$C/app/nginx/ssl/$(active_target)/privkey.pem")" = "600" ]
  check "01 certificate mode 644" [ "$(stat -c '%a' "$C/app/nginx/ssl/$(active_target)/fullchain.pem")" = "644" ]
else
  skip "01 release directory mode 700" "Windows filesystem does not enforce POSIX modes"
  skip "01 private key mode 600" "Windows filesystem does not enforce POSIX modes"
  skip "01 certificate mode 644" "Windows filesystem does not enforce POSIX modes"
fi

new_case success_repeat >/dev/null
install_previous
OLD_TARGET="$(active_target)"
sleep 1
install_previous; INSTALL_RC=$?
check "02 repeat install rc" [ "$INSTALL_RC" -eq 0 ]
check_pair "02 repeat install pair valid"
check_ne "02 repeat install switched release" "$OLD_TARGET" "$(active_target)"
check "02 previous release retained" [ -d "$C/app/nginx/ssl/$OLD_TARGET" ]

# ---------------------------------------------------------------------------
# 3-9: pre-switch failures must leave the previous release active.
# ---------------------------------------------------------------------------
for scenario in copy_cert_fail copy_key_fail chmod_fail validate_fail symlink_fail switch_fail; do
  new_case "$scenario" >/dev/null
  install_previous
  GOOD="$(active_target)"
  case "$scenario" in
    copy_cert_fail) cat > "$C/mock/cp" <<'EOS'
#!/usr/bin/env bash
case "$*" in *"/dev/null"*) exec /bin/cp "$@" ;; *"fullchain.pem") exit 12 ;; esac
exec /bin/cp "$@"
EOS
    ;;
    copy_key_fail) cat > "$C/mock/cp" <<'EOS'
#!/usr/bin/env bash
case "$*" in *"/dev/null"*) exec /bin/cp "$@" ;; *"privkey.pem") exit 13 ;; esac
exec /bin/cp "$@"
EOS
    ;;
    chmod_fail) printf '#!/usr/bin/env bash\nexit 14\n' > "$C/mock/chmod" ;;
    validate_fail) cat > "$C/mock/openssl" <<'EOS'
#!/usr/bin/env bash
case "$*" in *x509*) exit 15 ;; esac
exec "$REAL_OPENSSL" "$@"
EOS
    ;;
    symlink_fail) printf '#!/usr/bin/env bash\nexit 16\n' > "$C/mock/ln" ;;
    switch_fail) cat > "$C/mock/mv" <<'EOS'
#!/usr/bin/env bash
case "$*" in *.new*) exit 17 ;; esac
exec /bin/mv "$@"
EOS
    ;;
  esac
  chmod +x "$C/mock/"* 2>/dev/null || true
  run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" \
    "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl" >/dev/null
  SCENARIO_RC=$?
  check "$scenario install failed" [ "$SCENARIO_RC" -ne 0 ]
  check_target "$scenario previous release remains active" "$GOOD"
  check_pair "$scenario previous pair remains valid"
done

# 9b: sync failure AFTER the atomic switch must be recoverable.
new_case sync_fail >/dev/null
install_previous
OLD_TARGET="$(active_target)"
printf '#!/usr/bin/env bash\nexit 18\n' > "$C/mock/sync"
chmod +x "$C/mock/sync"
run_lib "$C" tls_install_release "$C/le/taisartownhub.com/fullchain.pem" \
  "$C/le/taisartownhub.com/privkey.pem" "$C/app/nginx/ssl" >/dev/null
SYNC_RC=$?
check "09 sync failure reported" [ "$SYNC_RC" -ne 0 ]
check_ne "09 sync failure happened after switch" "$OLD_TARGET" "$(active_target)"
check_pair "09 switched pair itself is valid"
run_lib "$C" tls_restore_release "$C/app/nginx/ssl" "$OLD_TARGET" >/dev/null
check_target "09 previous release can be restored" "$OLD_TARGET"
check_pair "09 restored pair valid"

# ---------------------------------------------------------------------------
# 10-16: invalid inputs through the real bootstrap script.
# ---------------------------------------------------------------------------
declare -a bad_names=(invalid_cert invalid_key mismatch missing_san expired near_expiry missing_key)
for name in "${bad_names[@]}"; do
  new_case "$name" >/dev/null
  case "$name" in
    invalid_cert) echo garbage > "$C/le/taisartownhub.com/fullchain.pem" ;;
    invalid_key) echo garbage > "$C/le/taisartownhub.com/privkey.pem" ;;
    mismatch) make_cert "$C/other" other.com 30 >/dev/null; cp "$C/other/privkey.pem" "$C/le/taisartownhub.com/privkey.pem" ;;
    missing_san) make_cert "$C/le/taisartownhub.com" taisartownhub.com 30 'DNS:taisartownhub.com' >/dev/null ;;
    expired) cat > "$C/mock/openssl" <<'EOS'
#!/usr/bin/env bash
case "$*" in *checkend*) exit 1 ;; esac
exec "$REAL_OPENSSL" "$@"
EOS
      chmod +x "$C/mock/openssl" ;;
    near_expiry) make_cert "$C/le/taisartownhub.com" taisartownhub.com 1 'DNS:taisartownhub.com,DNS:www.taisartownhub.com,DNS:api.taisartownhub.com' >/dev/null ;;
    missing_key) rm -f "$C/le/taisartownhub.com/privkey.pem" ;;
  esac
  run_script_env "$C" tls-bootstrap.sh "" --email admin@example.com --confirm-dns
  check_rc_nonzero "$name bootstrap failed"
  check_no_target "$name left no active certificate"
done

# ---------------------------------------------------------------------------
# 17-28: renewal scenarios with an existing release.
# ---------------------------------------------------------------------------
renew_case() { # name state expected_rc env mode desc [args...]
  local name="$1" state="$2" expected="$3" envs="$4" mode="$5" desc="$6"; shift 6
  new_case "$name" "$state" >/dev/null
  install_previous
  BEFORE="$(active_target)"
  BEFORE_COUNT="$(release_count)"
  run_script_env "$C" tls-renew.sh "$envs" "$@"
  check_rc "$desc rc" "$expected"
  check_pair "$desc pair valid"
  case "$mode" in
    new) check_ne "$desc installed a new release" "$BEFORE" "$(active_target)" ;;
    same) check_target "$desc preserved previous release" "$BEFORE" ;;
    rollback) check_target "$desc rolled back to previous release" "$BEFORE" ;;
    *) fail "unknown renew_case mode: $mode" ;;
  esac
  if [ "$mode" = "same" ]; then
    check_eq "$desc did not add a release directory" "$BEFORE_COUNT" "$(release_count)"
  fi
  if [ "$state" = "running" ]; then
    check_state "$desc nginx original running state restored" running
  else
    check_state "$desc nginx original stopped state preserved" stopped
    check_log_absent "$desc did not start nginx" "compose start"
  fi
}

renew_case certbot_fail running 1 'FAIL_CERTBOT=1' same "17 certbot failure"
renew_case certbot_fail_stopped stopped 1 'FAIL_CERTBOT=1' same "18 certbot failure (nginx stopped)"
renew_case dry_run running 0 '' same "19 dry-run success" --dry-run
renew_case dry_run_stopped stopped 0 '' same "20 dry-run success (nginx stopped)" --dry-run
renew_case dry_run_fail running 1 'FAIL_CERTBOT=1' same "21 dry-run failure" --dry-run
renew_case stop_fail running 1 'FAIL_STOP=1' same "22 nginx stop failure"
renew_case nginx_t_fail running 1 'FAIL_NGINX_T=1' rollback "24 nginx config test failure"
renew_case reload_fail running 1 'FAIL_RELOAD=1' rollback "25 nginx reload failure"
renew_case success running 0 '' new "26 successful renewal"
renew_case success_stopped stopped 0 '' new "27 successful renewal (nginx stopped)"

# 23: nginx start failure cannot restore the original running state, but the
# previous certificate release must still be rolled back and rc must be non-zero.
new_case start_fail running >/dev/null
install_previous
OLD_TARGET="$(active_target)"
run_script_env "$C" tls-renew.sh "FAIL_START=1"
check_rc "23 nginx start failure rc" 1
check_target "23 nginx start failure rolls back previous release" "$OLD_TARGET"
check_pair "23 nginx start failure pair valid"
check_state "23 nginx start failure leaves nginx stopped (recovery failed)" stopped

# 28: sync failure after switch must roll back the live release.
new_case sync_renew >/dev/null
install_previous
OLD_TARGET="$(active_target)"
printf '#!/usr/bin/env bash\nexit 19\n' > "$C/mock/sync"
chmod +x "$C/mock/sync"
run_script_env "$C" tls-renew.sh ""
check_rc "28 sync failure rc" 1
check_target "28 sync failure rolled back previous release" "$OLD_TARGET"
check_pair "28 sync failure pair valid"
check_state "28 sync failure restored nginx" running

# 29: rollback failure after a post-switch failure must be reported as failure.
new_case recovery_fail >/dev/null
install_previous
NEW_BEFORE="$(active_target)"
cat > "$C/mock/mv" <<'EOS'
#!/usr/bin/env bash
case "$*" in *.rollback*) exit 20 ;; esac
exec /bin/mv "$@"
EOS
chmod +x "$C/mock/mv"
run_script_env "$C" tls-renew.sh "export FAIL_START=1"
check_rc_nonzero "29 failed recovery reported as failure"
check_ne "29 detected the post-switch failure" "$NEW_BEFORE" "$(active_target)"
check_pair "29 active pair is still internally valid"

# 30-31: INT/TERM interruption during certbot must restore nginx and preserve certs.
for sig in TERM INT; do
  new_case "signal_$sig" >/dev/null
  install_previous
  OLD_TARGET="$(active_target)"
  run_script_env "$C" tls-renew.sh "export TRIGGER_SIGNAL=$sig"
  check_rc_nonzero "$sig interruption returns failure"
  check_target "$sig interruption preserves previous release" "$OLD_TARGET"
  check_pair "$sig interruption pair valid"
  check_state "$sig interruption restores nginx" running
done

# ---------------------------------------------------------------------------
# 32-36: bootstrap with nginx originally running vs stopped and failure paths.
# ---------------------------------------------------------------------------
for state in stopped running; do
  new_case "bootstrap_$state" "$state" >/dev/null
  run_script_env "$C" tls-bootstrap.sh "" --email admin@example.com --confirm-dns
  check_rc "32 bootstrap nginx=$state succeeds" 0
  check_pair "32 bootstrap nginx=$state pair valid"
  check_state "32 bootstrap nginx=$state original state" "$state"
  if [ "$state" = stopped ]; then
    check_log_absent "32 stopped nginx not started" "compose start"
  else
    check_log "32 running nginx restored" "compose start"
  fi
done

new_case bootstrap_certbot_fail running >/dev/null
run_script_env "$C" tls-bootstrap.sh "export FAIL_CERTBOT=1" --email admin@example.com --confirm-dns
check_rc_nonzero "33 bootstrap certbot failure"
check_no_target "33 bootstrap certbot failure leaves no active cert"
check_state "33 bootstrap certbot failure restores nginx" running

new_case first_install_start_fail running >/dev/null
run_script_env "$C" tls-bootstrap.sh "export FAIL_START=1" --email admin@example.com --confirm-dns
check_rc_nonzero "34 first install start failure"
check_no_target "34 first install start failure rolls back current"
check_state "34 first install start failure reports nginx not restored" stopped

new_case first_install_nginx_t_fail running >/dev/null
run_script_env "$C" tls-bootstrap.sh "export FAIL_NGINX_T=1" --email admin@example.com --confirm-dns
check_rc_nonzero "35 first install nginx -t failure"
check_no_target "35 first install nginx -t failure rolls back current"
check_state "35 first install nginx -t failure leaves nginx running (bad config)" running

printf '\nTOTAL pass=%d fail=%d skip=%d\n' "$PASS" "$FAIL" "$SKIP"
[ "$FAIL" -eq 0 ]
