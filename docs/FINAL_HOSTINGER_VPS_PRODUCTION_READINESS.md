# FINAL HOSTINGER VPS PRODUCTION READINESS

## Status
**NOT READY — BLOCKERS REMAIN** (repo-side deployment defects addressed; no VPS/Docker runtime validation).

## Branch / SHA
- Branch: `feat/agency-ui-repair-deploy`
- Baseline for this closure pass: `e591fed968816ef7221f2a422158ba263740090c`
- Final SHA: see final delivery commit in git log/chat.

## Defect closure (repo-side)

| Defect | Status | Fix/Evidence |
|---|---|---|
| 1. First-install backup failure | **FIXED (repo-side)** | `deploy.sh` now builds images, starts mysql/redis/clamav, waits for health, runs backup before migrations; backup failure stops deployment. `backup.sh` records initial-install when no app tables exist, verifies gzip integrity, default backup outside repo. |
| 2. TLS certificate bootstrap | **FIXED (repo-side)** | Added `deployment/hostinger-vps/tls-bootstrap.sh` (requires `--confirm-dns`, no DNS changes, certbot standalone, safe perms, nginx reload). `preflight.sh`/`deploy.sh` require cert files before nginx. INSTALL.md has exact sequence. |
| 3. INSTALL env template reference | **FIXED** | INSTALL.md now references `deployment/hostinger-vps/.env.example`; script/docs references updated. |
| 4. APP_KEY first-install procedure | **FIXED (repo-side)** | Added `generate-app-key.sh`: secure random via openssl/urandom, Laravel `base64:` format, writes to `.env` chmod 600, refuses overwrite, no key printed. ENVIRONMENT.md updated. |
| 5. Smoke tests strict | **FIXED** | `smoke-test.sh` now fails on any critical check: services running, healthchecks healthy, TLS cert present/validity check, storage mounts, nginx /healthz, frontend HTTPS, API JSON health, clamdcheck, scheduler list, queue monitor. No warning-only critical path. |
| 6. Backup dir outside git / cleanliness | **FIXED** | Default backup root `/var/backups/taisartownhub` (outside repo), 700 perms, integrity checks, metadata, `BACKUP_RETENTION_DAYS` only when explicitly configured; no auto-delete by default. `.deploy/` `.backups/` ignored. |
| 7. Production CORS cleanup | **FIXED** | Removed localhost/127.0.0.1 from `nginx/nginx.conf` CORS map; only `https://taisartownhub.com` and `https://www.taisartownhub.com` allowed. |
| 8. Deployment safety | **FIXED (repo-side)** | deploy checks: pin required, clean tree, .env 600, required secrets non-empty, APP_DEBUG false, VITE_PUBLIC_DEMO_DATA not true, malware scan/fail-closed not disabled, TLS certs present, infra healthy before backup/migrations, backup required before migrations, smoke tests strict. Dangerous no-backup path requires explicit `--allow-no-backup-I-ACCEPT-DATA-LOSS-RISK`. |

## Runtime validation
- Docker/VPS runtime tests: **BLOCKED** (Docker not installed in this environment; no VPS provisioned).
- First-install/existing-install flow on real VPS: **NOT RUN**.
- TLS cert issuance on real DNS: **NOT RUN**.
- ClamAV clean/EICAR/unavailable runtime: **NOT RUN**.

## Important
- **Do not run `e591fed968816ef7221f2a422158ba263740090c` on production VPS as final deployment baseline.** Use the final corrected commit after this defect-closure pass is reviewed and runtime-validated.

## Final decision
**NOT READY — BLOCKERS REMAIN**