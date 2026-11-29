# Rollback & Recovery

## Rules

- Never run `migrate:fresh`, `db:wipe`, production seeders, or destructive cleanup in production.
- Add-column migration `down()` methods drop columns (data loss) — no automatic rollback is claimed for data migrations.
- A valid recovery point is **database + private vault from the same timestamp**.

## Rollback after a failed release

```bash
cd /srv/taisartownhub
docker compose stop backend frontend nginx worker scheduler

# Restore previous release code
git checkout <LAST_KNOWN_GOOD_SHA>
docker compose build

# Restore DB + matching private vault from backup (see BACKUP_AND_RESTORE.md)
# ... verified restore drill output required ...

docker compose up -d backend frontend nginx worker scheduler
curl -fsS https://api.taisartownhub.com/api/health
php artisan migrate:status
php artisan app:production-check --strict
```

## Failure scenarios

| Scenario | Action |
|----------|--------|
| App container unhealthy | `docker compose logs backend`; check APP_KEY/DB/Redis; restart service |
| DB unreachable | Health returns 503; restore DB from matching backup; keep app offline until integrity checks pass |
| Redis unreachable | Compose `CACHE/SESSION/QUEUE=redis` → restore Redis from `redis_data` volume; no silent fallback |
| ClamAV unavailable | Uploads blocked by fail-closed design; restore daemon — do NOT disable scanning |
| Private vault failure | Restore matching vault archive + APP_KEY; verify checksum; re-run `vault:encrypt` only if key changed |
| Suspected tenant leak | Preserve logs; revoke tokens; take app offline; restore known-good point; commission review |
| Bad migration | No automatic down for data migrations — restore DB from pre-migration backup |

## Verification after recovery

`migrate:status`, `app:production-check --strict`, `/api/health`, two-agency private-data spot check, audit log review.

Owner approval is required before any production rollback execution.
