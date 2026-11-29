# Hostinger VPS Deployment (Ubuntu 22.04/24.04 + Docker)

**Status: PREPARED — requires explicit owner approval before execution.**

## Prerequisites (owner provisions)

1. Hostinger VPS with Ubuntu 22.04 or 24.04, Docker Engine + Docker Compose plugin installed.
2. Domain `taisartownhub.com` pointing at VPS IP; `www` CNAME; `api` A/CNAME for backend.
3. TLS certificates for apex, www and api (Let's Encrypt recommended).
4. Secrets: `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD` — supplied securely at deploy time, never committed.

## Repository contains (verified)

- `docker-compose.yml` — 9 services: mysql:8.4, redis:7-alpine, clamav/clamav:1.4, migrate (one-shot), backend (php:8.3-fpm-alpine), frontend (node:22-alpine build → nginx static), nginx:1.27-alpine, queue worker, scheduler.
- `nginx/nginx.conf` — TLS 1.2/1.3, HSTS, CSP, CORS origin map, 50 MB upload body, `/healthz`.
- `backend/Dockerfile.prod` — php 8.3-fpm, required extensions incl. phpredis, runtime APP_KEY validation.
- `frontend/Dockerfile.prod` — node:22-alpine build (aligned with CI).
- `docker-compose.ci.yml` — test-only overrides with a **test-only** APP_KEY.
- Named volumes: `mysql_data`, `redis_data`, `clamav_data`, `private_vault`, `public_storage`.
- Only nginx publishes ports 80/443; MySQL/Redis/ClamAV remain internal.

## Exact manual deployment steps (run on VPS after approval)

```bash
# 1. Clone and checkout the approved release SHA
git clone https://github.com/mohsin-gohar/TaisarTownHub.git /srv/taisartownhub
cd /srv/taisartownhub
git checkout <APPROVED_RELEASE_SHA>

# 2. Create root .env (NEVER commit; chmod 600)
cat > .env <<'ENV'
APP_KEY=<generate-with: php artisan key:generate --show>
DB_ROOT_PASSWORD=<strong-random>
DB_PASSWORD=<strong-random>
REDIS_PASSWORD=<strong-random>
FRONTEND_URL=https://taisartownhub.com
TRUSTED_PROXIES=<vps-network-cidrs>
MAIL_MAILER=smtp
MAIL_HOST=<owner-smtp-host>
MAIL_USERNAME=<owner-smtp-user>
MAIL_PASSWORD=<owner-smtp-secret>
ENV
chmod 600 .env

# 3. Provide TLS certs
mkdir -p nginx/ssl
# place fullchain.pem and privkey.pem here (owner-supplied)

# 4. Validate configuration
docker compose config --quiet

# 5. Build images
docker compose build

# 6. Start data + infrastructure services
docker compose up -d mysql redis clamav
bash scripts/wait-for-compose-ready.sh 300 mysql redis clamav

# 7. Backup before migration (see BACKUP_AND_RESTORE.md)
./scripts/backup.sh /srv/backups/<timestamp>

# 8. Run migrations exactly once (controlled step)
docker compose run --rm migrate

# 9. Start application services
docker compose up -d backend frontend nginx worker scheduler

# 10. Health checks
curl -fsS https://api.taisartownhub.com/api/health
curl -fsS https://taisartownhub.com/
docker compose ps

# 11. Smoke tests (docs/PHASE_11_PRODUCTION_SMOKE_TEST_PLAN.md)
# 12. Monitor logs
docker compose logs -f --tail=200 backend worker scheduler nginx
```

## Rollback

See `ROLLBACK_AND_RECOVERY.md`. Never run `migrate:fresh`, `db:wipe`, production seeders, or destructive cleanup.

## Non-negotiable

No DNS/TLS/Hostinger account changes are made by this repository work. Owner executes them.
