# Phase 12 — Operations Runbook (as-built commands)

## Local development

```bash
cd backend
cp .env.example .env
php artisan key:generate
composer install
DB_DATABASE=<disposable_db> php artisan migrate --force
php artisan serve --host=127.0.0.1 --port=8080

cd frontend
npm ci
npm run dev:e2e -- --port 4173
```

Verified locally in this review: PHP 8.2.12, Node 26.6, 58/58 migrations, health 200.

## Database

- `php artisan migrate:status` — check pending.
- `php artisan migrate --force --no-interaction` — release window only (owner approval).
- `php artisan app:production-check --strict` — post-migration gate.
- Never `migrate:fresh` / `db:wipe` / production seeders / destructive cleanup.

## Cache / queue / sessions

- Active local config: `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`.
- Production compose config: Redis for all three (`REDIS_PASSWORD` required).
- Worker: `php artisan queue:work --tries=3 --timeout=90`.
- Failed jobs: `failed_jobs` table; weekly `queue:prune-failed --hours=168`.
- Scheduled tasks: `sanctum:prune-expired` daily, `saved-searches:send-alerts` hourly (`withoutOverlapping()`), `vault:purge-quarantine` daily (`withoutOverlapping()`), `queue:prune-failed` weekly. Safe dry-runs: `saved-searches:send-alerts --dry-run`, `vault:purge-quarantine --dry-run` (on branches that include the flag).
- Scheduler entry: `* * * * * php artisan schedule:run >> /dev/null 2>&1`.

## File storage / ClamAV

- Private disks: `documents`, `quarantine` (outside web root, `serve => false`).
- Encryption: `FILE_VAULT_ENCRYPTION=true`; key from `APP_KEY`; `php artisan vault:encrypt` after rotation.
- Quarantine purge: 30-day retention (`VAULT_QUARANTINE_RETENTION_DAYS`).
- ClamAV: `CLAMD_SOCKET=clamav:3310`, `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, timeout 30s. Unavailable scanner blocks uploads — never disable to fit hosting.

## Logs / health

- `GET /api/health` → DB + explicit integration statuses; 503 on DB failure.
- `php artisan app:production-check [--strict]` → PASS/WARN/FAIL table.
- Logs: `storage/logs` (daily, 14-day retention in template), `failed_jobs` table, nginx access/error logs.
- No secrets, paths, or stack traces in health responses.

## Verification commands used in this review

`php artisan test` (483/13), `npm run verify` (160/0), `npx playwright test`, `npx playwright test --config=playwright.cross-browser.config.ts`, `composer audit`, `npm audit`, `git ls-files` counts.
