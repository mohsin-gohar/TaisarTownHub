#!/usr/bin/env bash
# TaisarTownHub - Hostinger VPS read-only diagnostic script
# SAFE / READ-ONLY: inspects system, Docker, Nginx, Laravel deployment state.
# DOES NOT: print secrets, change DNS, restart/stop services, run migrations,
# modify DB, delete files/volumes/containers, or write deployment state.
set -u -o pipefail

TS="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
ROOT="$(pwd)"
REPORT="/tmp/taisartownhub-diagnose-${TS//[:]/-}.log"

# ---------- helpers ----------
redact() {
  # Redact common secret/token/password patterns from command output.
  sed -E \
    -e 's/(APP_KEY=)[^[:space:]]+/\1[REDACTED]/g' \
    -e 's/(PASSWORD=)[^[:space:]]+/\1[REDACTED]/g' \
    -e 's/(SECRET=)[^[:space:]]+/\1[REDACTED]/g' \
    -e 's/(TOKEN=)[^[:space:]]+/\1[REDACTED]/g' \
    -e 's/(DSN=)[^[:space:]]+/\1[REDACTED]/g' \
    -e 's/(Authorization:[[:space:]]*Bearer[[:space:]]+)[^[:space:]]+/\1[REDACTED]/gi' \
    -e 's/(mysql:\/\/[^:]+:)[^@]+@/\1[REDACTED]@/g' \
    -e 's/(redis:\/\/:[^@]+)@/redis:\/\/:[REDACTED]@/g'
}

section() { echo; echo "============================================================"; echo "== $1"; echo "============================================================"; }
run() { echo; echo "-- $*"; bash -lc "$*" 2>&1 | redact; }
has() { command -v "$1" >/dev/null 2>&1; }

# tee to report file as well
exec > >(tee "$REPORT") 2>&1

section "TAISARTOWNHUB READ-ONLY DIAGNOSTIC"
echo "timestamp_utc=$TS"
echo "cwd=$ROOT"
echo "report=$REPORT"
echo "NOTE: Read-only. No secrets printed. No services changed."

section "1) OS / KERNEL / HOST"
run "uname -a"
run "cat /etc/os-release 2>/dev/null || true"
run "hostnamectl 2>/dev/null || hostname"
run "uptime"
run "whoami && id"

section "2) CPU / RAM / DISK"
run "nproc || true"
run "free -h || true"
run "df -h"
run "lsblk 2>/dev/null || true"

section "3) DOCKER / COMPOSE AVAILABILITY"
if has docker; then
  run "docker --version"
  run "docker info --format '{{json .ServerVersion}}' 2>/dev/null || docker info 2>/dev/null | sed -n '1,40p'"
else
  echo "docker: NOT FOUND"
fi
if docker compose version >/dev/null 2>&1; then
  run "docker compose version"
elif has docker-compose; then
  run "docker-compose --version"
else
  echo "docker compose: NOT FOUND"
fi

section "4) DEPLOYMENT DIRECTORY / GIT STATE"
echo "Checking for deployment markers in current directory..."
for f in docker-compose.yml .env nginx/nginx.conf deployment/hostinger-vps/deploy.sh backend/artisan; do
  if [ -e "$f" ]; then echo "FOUND: $f"; else echo "MISSING: $f"; fi
done
if [ ! -f docker-compose.yml ]; then
  echo "WARNING: docker-compose.yml not found in cwd. Run this script from the repo/deployment root."
  echo "Try: find / -maxdepth 5 -name docker-compose.yml 2>/dev/null | grep taisar || true"
fi
if has git && git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  run "git rev-parse --abbrev-ref HEAD"
  run "git rev-parse HEAD"
  run "git status --short --branch"
  run "git remote -v"
  run "git log --oneline -n 5 --decorate"
else
  echo "git repo: NOT DETECTED in cwd"
fi

section "5) DOCKER COMPOSE PROJECT / CONTAINERS"
if docker compose version >/dev/null 2>&1 && [ -f docker-compose.yml ]; then
  run "docker compose ps -a"
  run "docker compose config --services 2>/dev/null || true"
  run "docker compose images 2>/dev/null || true"
else
  echo "Skipping compose checks (docker compose unavailable or docker-compose.yml missing)."
fi
if has docker; then
  run "docker ps -a --format 'table {{.Names}}\t{{.Status}}\t{{.Ports}}\t{{.Image}}'"
fi

section "6) CONTAINER HEALTH / RESTARTS (EXPECTED SERVICES)"
# Expected from repo docker-compose.yml
EXPECTED_CONTAINERS="taisartownhub-mysql taisartownhub-redis taisartownhub-clamav taisartownhub-frontend taisartownhub-nginx taisartownhub-worker"
EXPECTED_SERVICES="mysql redis clamav migrate backend frontend nginx worker scheduler"
echo "Expected services: $EXPECTED_SERVICES"
echo "Expected fixed-name containers: $EXPECTED_CONTAINERS (backend may be scaled without fixed name)"
if has docker; then
  for c in $EXPECTED_CONTAINERS; do
    if docker inspect "$c" >/dev/null 2>&1; then
      echo; echo "-- container: $c"
      docker inspect --format 'name={{.Name}} status={{.State.Status}} health={{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}} restartCount={{.RestartCount}} startedAt={{.State.StartedAt}} exitCode={{.State.ExitCode}}' "$c" 2>&1 | redact
    else
      echo "-- container: $c NOT FOUND"
    fi
  done
  echo; echo "-- backend replicas (service=backend)"
  if docker compose version >/dev/null 2>&1 && [ -f docker-compose.yml ]; then
    ids=$(docker compose ps -q backend 2>/dev/null || true)
    if [ -n "$ids" ]; then
      for id in $ids; do
        docker inspect --format 'id={{.Id}} name={{.Name}} status={{.State.Status}} health={{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}} restart={{.RestartCount}}' "$id" 2>&1 | redact
      done
    else
      echo "No backend containers found via docker compose ps -q backend"
    fi
  fi
fi

section "7) DOCKER NETWORKS / VOLUMES"
if has docker; then
  run "docker network ls"
  run "docker volume ls"
  run "docker volume ls --format '{{.Name}}' | grep -i taisar || true"
fi

section "8) NGINX STATUS / CONFIG VALIDITY"
if has docker && docker inspect taisartownhub-nginx >/dev/null 2>&1; then
  run "docker exec taisartownhub-nginx nginx -t"
  run "docker exec taisartownhub-nginx nginx -T 2>&1 | sed -n '1,220p'"
else
  echo "taisartownhub-nginx container not found; checking host nginx"
  if has nginx; then run "nginx -t"; else echo "host nginx: not found"; fi
fi
if has systemctl; then
  run "systemctl is-active nginx 2>/dev/null || true"
  run "systemctl status nginx --no-pager -l 2>/dev/null | sed -n '1,60p' || true"
fi

section "9) PHP-FPM / LARAVEL BACKEND STATE"
if docker compose version >/dev/null 2>&1 && [ -f docker-compose.yml ]; then
  run "docker compose exec -T backend php -v | sed -n '1,5p'"
  run "docker compose exec -T backend php-fpm -tt 2>&1 | tail -n 30"
  run "docker compose exec -T backend php artisan --version 2>&1 | tail -n 20"
  run "docker compose exec -T backend php artisan route:list --path=health 2>&1 | tail -n 40"
  run "docker compose exec -T backend php artisan about --json 2>&1 | redact | tail -n 120"
  run "docker compose exec -T backend sh -lc 'ls -ld storage bootstrap/cache storage/app/private storage/app/public 2>/dev/null || true'"
fi

section "10) MYSQL / REDIS / CLAMAV / QUEUE / SCHEDULER (READ-ONLY)"
if docker compose version >/dev/null 2>&1 && [ -f docker-compose.yml ]; then
  echo "MySQL health:"; docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' taisartownhub-mysql 2>/dev/null || echo "unknown"
  echo "Redis health:"; docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' taisartownhub-redis 2>/dev/null || echo "unknown"
  echo "ClamAV health:"; docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' taisartownhub-clamav 2>/dev/null || echo "unknown"
  run "docker compose exec -T clamav clamdcheck.sh 2>&1 | tail -n 20"
  run "docker compose exec -T worker php artisan queue:monitor redis:default --max=100000 2>&1 | tail -n 40"
  run "docker compose exec -T scheduler php artisan schedule:list 2>&1 | tail -n 60"
  run "docker compose exec -T backend php artisan migrate:status 2>&1 | tail -n 60"
fi

section "11) PORTS 80/443 / LISTENERS"
if has ss; then run "ss -lntp | egrep ':80 |:443 |:9000 |:3306 |:6379 |:3310 ' || ss -lntp | sed -n '1,60p'"; fi
if has netstat; then run "netstat -lntp 2>/dev/null | egrep ':80 |:443 |:9000 |:3306 |:6379 |:3310 ' || true"; fi
if has ufw; then run "ufw status verbose 2>/dev/null || true"; fi
if has firewall-cmd; then run "firewall-cmd --list-all 2>/dev/null || true"; fi

section "12) DNS / HTTP / HTTPS HEALTH CHECKS"
for d in taisartownhub.com www.taisartownhub.com api.taisartownhub.com; do
  echo; echo "-- DNS: $d"
  if has dig; then dig +short "$d" || true
  elif has getent; then getent ahosts "$d" | awk '{print $1}' | sort -u || true
  elif has nslookup; then nslookup "$d" || true
  else echo "no DNS lookup tool found"; fi
done

echo; echo "-- External/public checks (from VPS)"
if has curl; then
  run "curl -sS -I --connect-timeout 10 --max-time 20 https://taisartownhub.com | sed -n '1,20p'"
  run "curl -sS -i --connect-timeout 10 --max-time 20 https://api.taisartownhub.com/api/health | sed -n '1,60p'"
  run "curl -sS -i --connect-timeout 10 --max-time 20 http://api.taisartownhub.com/api/health | sed -n '1,60p'"
else
  echo "curl: NOT FOUND"
fi

echo; echo "-- Local gateway checks (from VPS localhost)"
if has curl; then
  run "curl -sS -i --max-time 20 http://127.0.0.1/healthz | sed -n '1,40p'"
  run "curl -sS -ik --max-time 20 --resolve api.taisartownhub.com:443:127.0.0.1 https://api.taisartownhub.com/api/health | sed -n '1,80p'"
  run "curl -sS -ik --max-time 20 --resolve taisartownhub.com:443:127.0.0.1 https://taisartownhub.com/ | sed -n '1,30p'"
fi

section "13) TLS CERTIFICATE (READ-ONLY)"
if [ -f nginx/ssl/current/fullchain.pem ]; then
  run "openssl x509 -in nginx/ssl/current/fullchain.pem -noout -subject -issuer -dates -ext subjectAltName 2>&1 | sed -n '1,40p'"
  run "stat -c '%a %U %G %n' nginx/ssl/current/fullchain.pem nginx/ssl/current/privkey.pem 2>/dev/null || ls -l nginx/ssl/current/fullchain.pem nginx/ssl/current/privkey.pem 2>/dev/null || true"
else
  echo "nginx/ssl/current/fullchain.pem not found in cwd"
fi
if has curl; then
  run "curl -vk --connect-timeout 10 --max-time 20 https://api.taisartownhub.com/api/health 2>&1 | sed -n '1,80p'"
fi

section "14) ENV PRESENCE / SAFETY (NO VALUES)"
if [ -f .env ]; then
  run "stat -c '%a %U %G %n' .env 2>/dev/null || stat -f '%Lp %N' .env 2>/dev/null || ls -l .env"
  echo "-- required key presence (values hidden)"
  for k in APP_ENV APP_DEBUG APP_KEY APP_URL APP_API_PREFIX FRONTEND_URL VITE_API_URL VITE_SITE_URL \
           DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD \
           REDIS_HOST REDIS_PORT REDIS_PASSWORD CACHE_STORE SESSION_DRIVER QUEUE_CONNECTION \
           CORS_ALLOWED_ORIGINS SANCTUM_STATEFUL_DOMAINS TRUSTED_PROXIES \
           CLERK_AUTH_ENABLED CLERK_ALLOW_PRODUCTION \
           MALWARE_SCAN_ENABLED MALWARE_SCAN_FAIL_CLOSED CLAMD_SOCKET; do
    if grep -q "^${k}=" .env; then
      val="$(grep "^${k}=" .env | tail -n1 | cut -d= -f2- | tr -d '\r')"
      if [ -n "$val" ]; then echo "PRESENT: $k"; else echo "EMPTY:   $k"; fi
    else
      echo "MISSING: $k"
    fi
  done
else
  echo ".env NOT FOUND in cwd"
fi

section "15) RECENT LOGS (REDACTED, TAIL ONLY)"
if docker compose version >/dev/null 2>&1 && [ -f docker-compose.yml ]; then
  for svc in nginx backend worker scheduler migrate mysql redis clamav frontend; do
    echo; echo "--- logs: $svc (last 80 lines) ---"
    docker compose logs --tail=80 "$svc" 2>&1 | redact || true
  done
else
  echo "docker compose logs skipped"
fi

section "16) SUMMARY HINTS (NON-DESTRUCTIVE)"
cat <<'EOF'
Interpretation hints:
- DNS for api.taisartownhub.com missing/wrong -> fix DNS A/AAAA to VPS IP, wait propagation, reissue/verify TLS SAN.
- nginx unhealthy / config fail -> inspect nginx logs and nginx -T; validate upstream backend:9000 and /api fastcgi.
- backend unhealthy but running -> check backend logs, php-fpm, APP_KEY, DB/Redis connectivity, storage perms, bootstrap cache.
- /api/health returns 503 degraded -> Laravel up but DB/integration issue; check DB health and env.
- ERR_EMPTY_RESPONSE from public but localhost gateway works -> firewall/TLS/DNS/proxy/CDN/path issue.
- 502/503 from nginx -> upstream backend unavailable; check backend replicas, php-fpm, docker network.

Next: share this report (it redacts common secrets) for root-cause mapping.
EOF

echo
echo "DIAGNOSTIC COMPLETE (read-only). Report: $REPORT"