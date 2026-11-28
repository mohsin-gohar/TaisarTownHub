# Phase 11.3 — Production Database Provisioning Readiness

Status: **VERIFIED (local disposable MySQL) / PRODUCTION EXECUTION BLOCKED**

## Scope inspected

- `backend/config/database.php` — mysql driver, `utf8mb4` / `utf8mb4_unicode_ci`, `strict=true`, optional TLS CA via `MYSQL_ATTR_SSL_CA`, lock-wait timeout env.
- `backend/database/migrations/*.php` (58 files).
- `docs/BACKUP_RESTORE.md`, `scripts/backup.*`, `scripts/restore-drill.ps1`.
- `backend/.env.example` — DB env keys only, no credentials.

## Local evidence (disposable DB `taisartownhub_phase11`)

```
php artisan migrate --force   (DB_DATABASE=taisartownhub_phase11)
→ 58/58 migrations DONE, exit 0
→ 58 tables, migrations table = 58 rows
```
Log: `C:/Users/mohsi/AppData/Local/Temp/opencode/phase11-migrate.txt`

Notable migration: `2026_11_28_000002_complete_legacy_foreign_keys_and_indexes.php` checks all legacy references for orphans and **refuses to proceed** rather than nulling/discarding data — safe for production review.

## Provisioning requirements (prepared, not executed)

- MySQL 8.x (local 8.x-compatible MariaDB verified), `utf8mb4` / `utf8mb4_unicode_ci`.
- Least-privilege app user (example name `taisar` in root `.env.example`) with DML + DDL for migrations only during release; no root in app runtime.
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` from env; optional `MYSQL_ATTR_SSL_CA` for TLS.
- Connection limits sized for `backend` replicas + `worker` + `scheduler` + one-shot `migrate` (see capacity report).
- Pre-migration backup + integrity check (SHA-256 manifest) mandatory.

## Migration runbook summary

See `PHASE_11_MIGRATION_ROLLBACK_RUNBOOK.md` for the 10-step runbook. Never run `migrate:fresh`, `db:wipe`, production seeders, or destructive cleanup in production. Rollback is limited: `down()` methods on add-column migrations drop columns (data loss); irreversible data migrations must be restored from backup.

## Non-actions

No production database provisioned, contacted, or modified. No production migration executed. Local test used a disposable DB only. No production compatibility claim from SQLite results — MySQL was used.
