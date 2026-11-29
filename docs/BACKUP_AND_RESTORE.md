# Backup & Restore — VPS

## Valid recovery point

Database dump **+ private vault archive from the same timestamp**. Database-only or vault-only sets are incomplete.

## Assets

| Asset | Source | Requirement |
|-------|--------|-------------|
| MySQL | mysqldump logical backup | schema, rows, indexes, FKs |
| Private vault | `private_vault` volume (`storage/app/private`) | encrypted documents |
| APP_KEY | secret manager (separate from backups) | required to decrypt vault |
| Redis | `redis_data` volume / managed snapshot | needed if Redis-only queues/sessions used |

## Create backup (owner-approved)

```bash
./scripts/backup.sh /srv/backups/<timestamp>       # Linux VPS
# scripts fail closed if dump or vault missing/empty/corrupt; SHA-256 manifest only after checks
```

Credentials via `MYSQL_PWD` (not visible `-p` argument). SHA-256 provides integrity, **not encryption** — backup storage must be encrypted at rest.

## Restore drill (disposable only)

```powershell
pwsh -NoProfile -ExecutionPolicy Bypass -File scripts/restore-drill.ps1 -BackupDir <dir> -Scratch <scratch-dir>
```

Drill imports into a unique scratch DB, verifies table sets, row counts, indexes, FKs, `CHECK TABLE`, orphans, tenant ownership, and vault archive entries. It refuses non-loopback DB hosts unless `-AllowRemoteHost` is explicit and never touches the application DB.

## Retention

180-day local ceiling in scripts; off-site lifecycle suggested: 7 daily / 4 weekly / 6 monthly. Never delete DB, vault, or manifest independently.

## Status

- Scripts and contract reviewed: VERIFIED.
- Real backup + restore drill on VPS: **NOT TESTED** (B-16) — owner must execute before go-live.
- Off-site target: **BLOCKED** (B-08) — no authorized provider/credentials.
