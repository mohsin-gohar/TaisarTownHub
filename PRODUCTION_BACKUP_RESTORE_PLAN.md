# Production Backup & Restore Plan — TaisarTownHub

**Date:** 2026-12-03  
**Scope:** Repository inspection + production backup/restore planning. **No production backup executed. No restore executed. Never restore over production.**

## Status legend

- **Completed** — implemented in repository.
- **Verified locally** — exercised in local/simulated tests; not production.
- **Verified on production** — confirmed on live Hostinger production with evidence.
- **Requires credentials** — needs secret/config values not available here.
- **Requires manual dashboard action** — needs Hostinger/admin UI action.
- **Requires external service** — depends on external service/storage.
- **Blocked by hosting limitations** — current hosting cannot satisfy it as-is.

## 1. Backup assets inventory

| Asset | Location / source | Backup covered by repo scripts | Status |
|---|---|---|---|
| MySQL database | Hostinger MySQL (`DB_*`) | `scripts/backup.sh`, `scripts/backup.ps1`, `deployment/hostinger-vps/backup.sh` | Completed in repo; production schedule/execution **not verified** |
| Private document vault | `storage/app/private/documents` (local disk) | `scripts/backup.sh` and `backup.ps1` archive `documents` only; `deployment/hostinger-vps/backup.sh` archives `private_vault` Docker volume | Completed in repo; **quarantine not covered by scripts/backup.sh/ps1** |
| Quarantine | `storage/app/private/quarantine` (local disk) | **Not explicitly archived by `scripts/backup.sh`/`backup.ps1`**; VPS volume backup may include if inside `private_vault` volume layout. | **Gap / Requires manual dashboard action** |
| Public storage | `storage/app/public` / `public_storage` volume | `deployment/hostinger-vps/backup.sh` covers; `scripts/backup.sh/ps1` do **not** cover. | Gap on shared-hosting script |
| R2 objects | Cloudflare R2 private bucket (`AGENCY_DOCUMENTS_DISK=r2` when enabled) | **No R2 backup script in repo.** | **Requires external service; Requires manual dashboard action** |
| `.env` / secrets | server-side only | Not backed up by scripts; must be manually backed up securely with `chmod 600`. | Requires manual dashboard action |
| Code/artifact | git repo / deploy artifact | Git/source control; deployment artifact backup recommended. | Requires manual dashboard action |

## 2. Existing scripts (inspected)

### 2.1 `scripts/backup.sh` (Linux/shared-hosting style)

- Creates `tth_db_<stamp>.sql.gz`, `tth_vault_<stamp>.tar.gz` (documents only), SHA256 manifest.
- Uses `mysqldump --single-transaction --routines --triggers --events --hex-blob`.
- Verifies gzip, dump completion marker, table count, vault archive.
- Fails if vault missing; fails if DB not mysql.
- Retention: deletes local artefacts older than 180 days in backup dir.
- **Does not back up quarantine, public storage, R2, or .env.**

### 2.2 `scripts/backup.ps1` (Windows)

- Similar DB + documents vault + SHA256 manifest. No quarantine/public/R2.

### 2.3 `deployment/hostinger-vps/backup.sh` (Docker/VPS)

- Backs up MySQL dump, `private_vault` volume, `public_storage` volume, metadata, SHA256SUMS.
- Enforces backup root outside git checkout, `700/600`, checksum verification.
- Optional retention via `BACKUP_RETENTION_DAYS`.
- **Does not back up R2.**

### 2.4 Restore scripts

- `scripts/restore-drill.ps1` — genuine MySQL restore drill into **unique scratch DB**, verifies checksums/gzip/schema/indexes/FKs/CHECK TABLE/row counts, extracts vault archive safely, verifies cleanup. Refuses non-loopback unless `-AllowRemoteHost`. **Never touches production DB.** 
- `deployment/hostinger-vps/restore.sh` — dangerous restore for Docker volumes/DB; requires explicit `--confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES`, checksum validation, db_name match. **Never run on production without isolated test and authorization.**
- `deployment/hostinger-vps/backup.sh` pairs with restore; `deployment/hostinger-vps/rollback.sh` exists.

## 3. Production backup procedure (manual/authorized)

**Requires manual dashboard action. No production backup executed here.**

1. **Database**:
   ```bash
   umask 077
   BACKUP_ROOT=/var/backups/taisartownhub/$(date -u +%Y%m%dT%H%M%SZ)
   mkdir -p "$BACKUP_ROOT"
   chmod 700 "$BACKUP_ROOT"
   MYSQL_PWD='<db-password>' mysqldump --single-transaction --routines --triggers --events --hex-blob \
     -h <DB_HOST> -P <DB_PORT> -u <DB_USER> <DB_NAME> | gzip > "$BACKUP_ROOT/db.sql.gz"
   gzip -t "$BACKUP_ROOT/db.sql.gz"
   ```
   Do not print DB password.

2. **Private files**: archive `storage/app/private/documents` and `storage/app/private/quarantine` separately with checksums. Verify tar listings. Ensure permissions `700/600`.
3. **Public storage**: archive `storage/app/public` if used.
4. **R2 objects** (when R2 enabled): use private, scoped R2 credentials to export/copy objects to a separate private backup bucket/location. Maintain object key inventory and checksums/manifests. **Requires external service; Requires credentials**. No public backup bucket.
5. **Config**: secure encrypted backup of `.env` and deployment secrets outside web root and outside git. Never commit.
6. **Checksums**: `sha256sum` manifest for every artefact; verify after creation.
7. **Offsite**: copy encrypted backups to offsite/private storage with access control and retention. **Requires external service**.
8. **Permissions**: backup dirs `700`, files `600`, owned by deployment/backup user.

## 4. Retention policy

| Asset | Recommended retention | Current repo default | Status |
|---|---:|---|---|
| Local DB dumps | 14-30 days local; 180 days offsite minimum per policy need | `backup.sh` deletes local >180 days | Requires manual dashboard action |
| Private vault/quarantine archives | Match DB retention; legal hold if required | 180 days local in script | Requires manual dashboard action |
| R2 object backups | Versioned/retained per business/legal need | None implemented | Requires external service |
| Offsite encrypted backups | >=180 days or business requirement | External | Requires external service |

## 5. Restore procedure (isolated test DB only)

**Never restore over production.**

1. Select backup set and verify `sha256sum -c` / manifest.
2. Verify gzip/tar integrity.
3. Create a **new isolated scratch/test database** (never production DB name). 
4. Restore dump:

```bash
gunzip -c db.sql.gz | mysql -h <host> -P <port> -u <user> -p <scratch_db>
```

5. Run integrity checks: table count, `CHECK TABLE` on critical tables, row counts, FK/orphan checks, `migrate:status` on matching code.
6. Extract file archives into scratch directory; verify path traversal safety and file counts.
7. For R2, restore to a separate private test bucket/prefix, never overwrite production objects.
8. Smoke test app against isolated environment only.
9. Drop scratch DB and remove scratch files after verification; confirm cleanup.

`restore-drill.ps1` already models this for MySQL + vault archive on Windows/local MySQL.

## 6. Rollback plan

- Before any production migration/deploy: verified DB backup + file backup + `.env` backup + R2 inventory/snapshot plan.
- App rollback: redeploy previous artifact; do not overwrite `.env`; `config:clear`, `config:cache`, `queue:restart`.
- DB rollback: **do not** run down migrations blindly; restore verified backup to isolated DB first, validate, then follow approved disaster-recovery procedure. **Never restore over production during normal rollback.**
- R2 rollback: keep prior objects until new writes verified; no mass delete.
- Quota tables: additive; no automatic drop.

## 7. Gaps / blockers

| Gap | Status |
|---|---|
| No production backup schedule/location/retention evidence | Requires manual dashboard action; Blocked |
| `scripts/backup.sh` omits quarantine and public storage | Completed in repo as limitation; Requires manual dashboard action to fix/process |
| No R2 object backup/export strategy implemented | Requires external service; Requires manual dashboard action |
| No restore drill executed against real production backup set | Requires manual dashboard action; Blocked |
| Offsite encrypted backup not verified | Requires external service; Requires manual dashboard action |
| `.env` secret backup process not verified | Requires manual dashboard action |

---

## 8. Final architecture addendum (2026-12-03)

**Status:** Implemented locally (scripts + documented procedures); **Verified on live Hostinger: none**; **Requires manual setup**; **Requires external service** for offsite/R2; **Blocked** until owner authorises and executes.

The database boundary is unchanged: **Hostinger MySQL is the single source of truth**. No D1, no second application database, no website migration. Recovery is split by asset:

| Asset | Recovery strategy | Status |
|---|---|---|
| Hostinger MySQL | `mysqldump --single-transaction --routines --triggers --events --hex-blob`; SHA256; encrypted offsite copy; restore ONLY into isolated scratch DB | Implemented procedure; requires manual setup |
| Local private documents (`storage/app/private/documents`) | tar archive + SHA256; verify tar listing; restore to scratch storage | Script exists; manual |
| Quarantine (`storage/app/private/quarantine`) | **must be archived separately** — `scripts/backup.sh/ps1` do not cover it | Gap; manual fix |
| Public application media (`storage/app/public`) | VPS `backup.sh` covers volume; shared-hosting scripts do not | Gap; manual fix |
| Cloudflare R2 objects | Private bucket-scoped inventory export (`CloudflareR2Storage::listObjects`/`orphanKeys` as read-only helpers), object checksum manifest, copy to separate private backup location; versioning/lifecycle per policy; **never public** | Requires external service; no repo script yet |
| Encryption keys | Back up `APP_KEY`/`.env` encrypted, mode 600, offsite; vault key derives from `APP_KEY` — **never regenerate** | Requires manual setup |
| Remote scanner config | Back up `/etc/tth-scanner/env` encrypted; rotate `MALWARE_REMOTE_TOKEN`/`SIGNING_KEY` on both sides together; scanner retains no file bytes by design | Requires manual setup |

**Checksum verification:** `sha256sum -c manifest` / `Get-FileHash` before any restore. `restore-drill.ps1` verifies schema, indexes, FKs, row counts, `CHECK TABLE`, vault extraction and cleanup into a unique scratch DB; it refuses non-loopback hosts unless explicitly allowed and never targets the application DB.

**Restore rule:** never restore over the live production database. Restore into an isolated scratch DB, verify, then follow an explicitly authorised disaster-recovery procedure. No `migrate:fresh`, `db:wipe`, `DROP DATABASE`, or destructive SQL.

**R2 switch rollback:** set `AGENCY_DOCUMENTS_DISK=documents` and rebuild config; keep prior R2 objects until new writes are verified; no mass delete of objects.
