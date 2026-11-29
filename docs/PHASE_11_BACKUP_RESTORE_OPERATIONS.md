# Phase 11.10 — Backup, Retention, Restore & Operations

Status: **PARTIALLY VERIFIED** (runbook/scripts reviewed; live restore drill NOT TESTED)

## Existing assets

- `docs/BACKUP_RESTORE.md` — defines valid recovery point = DB + private vault from same timestamp; DB-only/vault-only rejected.
- `scripts/backup.sh`, `scripts/backup.ps1` — fail closed on missing/empty/corrupt dumps or vault; SHA-256 manifest only after integrity checks; `MYSQL_PWD` (not visible `-p`).
- `scripts/restore-drill.ps1` — imports into unique scratch DB, verifies table sets/row counts/indexes/FKs/CHECK TABLE/orphans/tenant ownership/vault entries; refuses non-loopback hosts without explicit flag; never touches app DB.
- Retention: 180-day local ceiling; suggested off-site lifecycle 7 daily/4 weekly/6 monthly.

## Operational requirements (prepared)

| Area | Requirement | Status |
|------|-------------|--------|
| DB backups | Logical mysqldump with schema/rows/indexes/FKs | VERIFIED (docs/scripts) |
| Private vault backups | `storage/app/private/documents` archive with matching timestamp | VERIFIED (docs) |
| Encryption/key recovery | APP_KEY stored separately from backups; encrypted backup storage required | VERIFIED (docs) |
| Off-site target | Encrypted remote storage with owner credentials | BLOCKED — no authorized target |
| Retention | As above; never delete DB/vault/manifest independently | VERIFIED (docs) |
| Monitoring | Backup job failure alerts | BLOCKED — external monitoring account absent |
| Restore drills | `pwsh ... restore-drill.ps1 -BackupDir ... -Scratch ...` | NOT TESTED in this phase |
| Incident response | Keep app offline on integrity failure; use known-good recovery point | VERIFIED (docs) |
| Worker/scheduler monitoring | `queue:work` + `schedule:work` services with `restart: unless-stopped`; `failed_jobs` | VERIFIED (config) |
| Deployment rollback | Pinned images + backup restore; no automatic claim | VERIFIED (docs) |
| RPO/RTO | Not quantified by owner | OWNER APPROVAL REQUIRED |

## Non-actions

No production data uploaded anywhere. No backup modified/deleted. No paid service enabled. No restore claimed without a real drill. Generated backup file is not proof of restore.
