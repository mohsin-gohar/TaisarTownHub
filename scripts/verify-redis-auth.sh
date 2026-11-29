#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# Production Redis authentication verification.
#
# Prints ONLY PASS/FAIL lines. The Redis password is never printed, echoed
# or written to any log file by this script.
#
# Usage (on the VPS, repo root):
#   bash scripts/verify-redis-auth.sh
# Exit code 0 = every check PASS, 1 = at least one FAIL.
# ---------------------------------------------------------------------------
set -u

pass=0
fail=0
report() { # report <label> <PASS|FAIL>
  printf '%s: %s\n' "$1" "$2"
  if [ "$2" = "PASS" ]; then pass=$((pass + 1)); else fail=$((fail + 1)); fi
}

# --- 1. Redis refuses unauthenticated PING -------------------------------
# A protected server must answer NOAUTH, never PONG.
out=$(docker compose exec -T redis redis-cli ping 2>&1 </dev/null | tr -d '\r')
case "$out" in
  *NOAUTH*|*ERR*password*|*WRONGPASS*) report "redis-rejects-anonymous-ping" "PASS" ;;
  *)                                   report "redis-rejects-anonymous-ping" "FAIL" ;;
esac

# --- 2. Redis accepts the configured password ---------------------------
# REDISCLI_AUTH reads REDIS_PASSWORD from the container environment, so the
# value never appears in argv or in this script's output.
out=$(docker compose exec -T redis sh -c 'REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli ping' 2>&1 </dev/null | tr -d '\r')
case "$out" in
  *PONG*) report "redis-accepts-configured-password" "PASS" ;;
  *)      report "redis-accepts-configured-password" "FAIL" ;;
esac

# --- 3. Redis publishes no host port -------------------------------------
# Compose must not map 6379 anywhere, and the VPS host must not be listening
# on it either (redis lives inside the private compose network only).
if docker compose config 2>/dev/null | grep -E 'published:\s*"?6379' >/dev/null 2>&1; then
  report "redis-no-published-host-port" "FAIL"
elif command -v ss >/dev/null 2>&1 && ss -lnt 2>/dev/null | grep -q ':6379'; then
  report "redis-no-published-host-port" "FAIL"
else
  report "redis-no-published-host-port" "PASS"
fi

# --- 4. Laravel connects to Redis with the same password -----------------
# `cache:clear redis` forces the redis store specifically, so it must
# authenticate to complete regardless of CACHE_STORE. Exit code decides
# PASS/FAIL; output is swallowed so no connection detail or password can
# reach the report.
if docker compose exec -T backend php artisan cache:clear redis >/dev/null 2>&1; then
  report "laravel-redis-connect" "PASS"
else
  report "laravel-redis-connect" "FAIL"
fi

# --- 5. Queue worker authenticates to Redis ------------------------------
# The worker runs `queue:work redis`; an AUTH failure shows up in its logs.
# Container must be running and free of auth errors.
if docker compose ps --status running 2>/dev/null | grep -q worker; then
  if docker compose logs --tail=200 worker 2>/dev/null \
       | grep -Eiq 'NOAUTH|WRONGPASS|invalid password|AUTH .*failed|RedisException'; then
    report "worker-redis-connect" "FAIL"
  else
    report "worker-redis-connect" "PASS"
  fi
else
  report "worker-redis-connect" "FAIL"
fi

# --- 6. Backend boots with the injected REDIS_PASSWORD --------------------
# Booting artisan (and its cached env/config) with the production REDIS_
# PASSWORD present must succeed — a malformed/missing value aborts boot.
if docker compose exec -T backend php artisan migrate:status >/dev/null 2>&1; then
  report "backend-boot-with-redis-password" "PASS"
else
  report "backend-boot-with-redis-password" "FAIL"
fi

# ---------------------------------------------------------------------------
[ "$fail" -eq 0 ] && echo "OVERALL: PASS" || echo "OVERALL: FAIL"
[ "$fail" -eq 0 ]
