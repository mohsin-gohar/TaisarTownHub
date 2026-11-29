# FINAL BACKUP RESTORE EVIDENCE

## Status
**BLOCKED / NOT RUN (no Docker/VPS runtime available).**

## Repo-side evidence
- Created `deployment/hostinger-vps/backup.sh`: dumps MySQL via `docker compose exec` with `MYSQL_PWD`, validates non-empty dump, archives `private_vault` and `public_storage` volumes, records metadata.
- Created `deployment/hostinger-vps/restore.sh`: requires explicit `--confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES`, restores DB and volumes, warns to test on isolated env first.
- Scripts avoid printing secret values.

## Runtime evidence
| Item | Status | Notes |
|---|---|---|
| MySQL backup on running stack | **NOT RUN** | Docker not available in this environment |
| Private vault backup | **NOT RUN** | Docker not available |
| Public storage backup | **NOT RUN** | Docker not available |
| Restore drill on isolated env | **NOT RUN / BLOCKED** | No VPS/Docker runtime |
| Backup retention/access controls | **NOT RUN** | Requires VPS filesystem/cron/systemd configuration by owner |

## Required owner/VPS actions
1. Run backup on staging VPS after stack is healthy.
2. Perform restore drill on isolated non-production environment.
3. Verify restored DB integrity, private file access authorization, and media availability.
4. Configure encrypted/off-host backup storage and retention policy.