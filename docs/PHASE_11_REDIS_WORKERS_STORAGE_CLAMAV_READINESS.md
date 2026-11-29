# Phase 11.4 — Redis, Workers, Scheduler, Storage & ClamAV Readiness

Status: **PARTIALLY VERIFIED** (configuration verified locally; services not provisioned)

## Architecture source

`docker-compose.yml`, `backend/Dockerfile.prod`, `docker/entrypoint.sh`, `docker/php-prod.ini`, `routes/console.php`, `config/{cache,queue,session,malware,vault,filesystems}.php`.

| Dependency | Required service/config | Local verification | Hosting requirement | Failure behavior | Status |
|------------|-------------------------|--------------------|---------------------|------------------|--------|
| Redis | `redis:7-alpine`, `REDIS_PASSWORD` required; `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis` in compose | Config read; no redis-server/extension locally | Redis service or add-on | Cache/session/queue fail → app unavailable (no silent fallback in compose) | PARTIALLY VERIFIED / BLOCKED |
| Queue worker | `php artisan queue:work --tries=3 --timeout=90`; `restart: unless-stopped`; `failed_jobs` table + weekly prune | Config + `ProductionCheck` (4 scheduled tasks) | Long-running process supervisor | Job failures recorded in `failed_jobs`; visible | VERIFIED (config) / live worker NOT TESTED |
| Scheduler | `schedule:work` service; 4 tasks in `routes/console.php`; `withoutOverlapping()` on saved-search alerts and quarantine purge | `ProductionCheck`: 4 registered | Long-running process or external cron | Failed alert runs return FAILURE + log | VERIFIED (config) |
| Private storage | Named volumes `private_vault` → `storage/app/private`, `public_storage` → `storage/app/public`; `FILE_VAULT_ENCRYPTION=true` | Dir writability 7/7 in production-check | Persistent disk shared across replicas | Missing file → 410; failed writes throw (SecureFileStore) | VERIFIED (config) / shared-disk live test BLOCKED |
| ClamAV | `clamav/clamav:1.4`, `CLAMD_SOCKET=clamav:3310`, `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `CLAMD_TIMEOUT=30` | Config + fake-clamd protocol tests in prior phase | ClamAV daemon + signature updates | Unavailable/incomplete → upload blocked (fail-closed), never clean | PARTIALLY VERIFIED (real daemon BLOCKED) |

## Notes

- `backend/Dockerfile.prod` installs `phpredis` explicitly because Docker CI found the container could never become healthy without it — evidence that compose config was iterated against a real image build in CI.
- Shared hosting alternative (`CACHE_STORE=database`, `QUEUE_CONNECTION=sync`, malware disabled) exists only for demo/staging and reduces security — not used here.
- `nginx` binary and Docker daemon are absent locally: `nginx -t` and `docker compose config` could not be executed.

## Non-actions

No Redis/ClamAV daemon, worker, or scheduler process was started. No service provisioned.
