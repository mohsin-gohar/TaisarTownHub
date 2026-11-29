# Phase 12 — Backup & Restore Runbook (verified sources)

## Actual assets

- `scripts/backup.sh`, `scripts/backup.ps1` — fail closed on missing/empty/corrupt DB dump or private vault; SHA-256 manifest published only after both pass; `MYSQL_PWD` used (no visible `-p`).
- `scripts/restore-drill.ps1` — scratch-DB import, table/row/index/FK/check-table/orphan/tenant-ownership/vault verification; never touches application DB; requires `-AllowRemoteHost` for non-loopback.
- `docs/BACKUP_RESTORE.md` — valid recovery point = DB + private vault from same timestamp; DB-only/vault-only invalid.

## Create backup (owner-approved environment only)

```bash
./scripts/backup.sh <destination-dir>
# Windows:
powershell -ExecutionPolicy Bypass -File scripts/backup.ps1 -Destination <dir>
```

Verify manifest and matching timestamps before treating as a recovery point.

## Restore drill (disposable)

```powershell
pwsh -NoProfile -ExecutionPolicy Bypass -File scripts/restore-drill.ps1 -BackupDir <dir> -Scratch <scratch-dir>
```

## Requirements / gaps

| Item | Status |
|------|--------|
| DB + vault same timestamp | VERIFIED (documented contract) |
| Integrity check (SHA-256) | VERIFIED (scripts) |
| Encryption at rest for backup storage | REQUIRED — owner-provisioned (BLOCKED) |
| APP_KEY separate from backups | VERIFIED (docs) |
| Off-site target | BLOCKED — no authorized provider |
| Retention | 180-day local ceiling; off-site lifecycle documented |
| Real restore drill | NOT TESTED in this review (scripts inspected only) |

## Rules

No production data uploaded to unapproved service. No existing backup deleted/modified. No encryption key changed. A generated backup is not proof of restore; only a completed drill is.
