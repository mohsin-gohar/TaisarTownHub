# Phase 11.8 — Safe Database Migration & Rollback Runbook

Status: **PREPARED — PRODUCTION EXECUTION OWNER APPROVAL REQUIRED**

## Runbook (10 steps)

1. **Confirm release SHA** — record exact commit deployed; never migrate an unverified SHA.
2. **Confirm backup exists** — `scripts/backup.sh` / `backup.ps1` output with matching timestamp for DB + private vault.
3. **Verify backup integrity** — SHA-256 manifest; `CHECK TABLE` on a disposable import (see `scripts/restore-drill.ps1`).
4. **Review migration list** — `php artisan migrate:status`; identify pending files.
5. **Inspect destructive migrations** — grep `down()` for `dropColumn`/`dropIfExists`; note `2026_11_03_110000_add_role_to_users.php` drops `role`,`dealer_id` on rollback; `2026_11_05_110000_add_extra_fields_to_properties.php` drops 3 columns.
6. **Verify FK/index changes** — `2026_11_28_000002...` refuses to run when legacy orphans exist; reconcile explicitly, never null silently.
7. **Test on disposable MySQL** — done locally: `DB_DATABASE=taisartownhub_phase11 php artisan migrate --force` → 58/58 DONE, exit 0 (log `phase11-migrate.txt`).
8. **Record rollback limitations** — add-column rollbacks discard data; irreversible data migrations require backup restore; no automatic down claimed.
9. **Post-migration checks** — `php artisan migrate:status` (all Ran), `php artisan app:production-check --strict`, tenant/finance integrity spot checks, `/api/health`.
10. **Owner approval** — explicit written authorization before any production execution.

## Commands (require owner approval before running in production)

```bash
php artisan migrate:status
php artisan migrate --force --no-interaction
php artisan migrate:status
php artisan app:production-check --strict
```

## Never automatic

`migrate:fresh`, `db:wipe`, production seeders, destructive cleanup, unreviewed migrations. One-shot compose `migrate` service is the only intended production migration path; replicas run with `RUN_MIGRATIONS=false`.

## Non-actions

No production migration executed. Local test used disposable DB only.
