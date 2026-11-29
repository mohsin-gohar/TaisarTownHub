# Phase 12 — Deployment Runbook (prepared, NOT authorized)

## Status

**DEPLOYMENT BLOCKED — owner approval required.** No deployment was performed.

## Gates (all open)

1. DNS: create `api` record; confirm apex/www canonical strategy (currently apex/www 200, `api.` NXDOMAIN).
2. Host: provision PHP/Laravel-capable host with Redis, ClamAV, workers, scheduler, shared storage.
3. TLS: certificates for apex/www/api into `nginx/ssl/`; confirm renewal.
4. Secrets: `APP_KEY`, DB/Redis passwords, mail/OAuth (optional) via env/secret manager.
5. DB: provision MySQL 8.x + least-privilege user; authorize migration window.
6. Backups: encrypted off-site target + validated restore drill.
7. CI: make base green — backend suite, backend image, backup drill currently FAIL on `1a899db`.
8. Security: integrate unmerged P1 fixes (ClamAV, vault, role delegation, tenant guard).
9. Owner written go-live authorization + maintenance window.

## Release steps (require all gates)

```bash
# 1. confirm SHA
git rev-parse HEAD

# 2. backup + verify (scripts already in repo)
./scripts/backup.sh <destination>            # or backup.ps1
# verify SHA-256 manifest before continuing

# 3. build (reproducible, pinned lockfiles)
cd backend && composer install --no-dev --prefer-dist
cd ../frontend && npm ci && npm run build

# 4. migrate via one-shot service only
docker compose run --rm migrate             # RUN_MIGRATIONS=true, MIGRATIONS_ONLY=true

# 5. post-checks
php artisan migrate:status
php artisan app:production-check --strict
curl -fsS https://api.<host>/api/health
```

## Rollback limitations

- `down()` on add-column migrations drops columns (data loss).
- Irreversible data migrations require backup restore.
- No automatic rollback is claimed; pinned images + backup restore are the mechanism.
- Never run `migrate:fresh`, `db:wipe`, production seeders, or destructive cleanup.

## Smoke tests

See `PHASE_12_PRODUCTION_SMOKE_TEST_PLAN.md` (or `docs/PHASE_11_PRODUCTION_SMOKE_TEST_PLAN.md`). Do not run against production without authorization.
