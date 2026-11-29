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
| 1. First-install backup failure | **FIXED (repo-side)** | `deploy.sh` builds images, starts mysql/redis/clamav, waits for health, runs backup before migrations; backup failure stops deployment. `backup.sh` records initial-install, verifies gzip integrity, default backup outside repo. |
| 2. TLS certificate bootstrap | **FIXED (repo-side)** | `tls-bootstrap.sh` requires `--confirm-dns`, records nginx state, stops nginx only if needed, restores original state on failure via trap, validates cert/key/SANs/expiry, installs atomically, reloads nginx only after valid install, never triggers full app deployment. |
| 3. INSTALL env template reference | **FIXED** | INSTALL.md references `deployment/hostinger-vps/.env.example`. |
| 4. APP_KEY first-install procedure | **FIXED (repo-side)** | `generate-app-key.sh` uses secure random, Laravel `base64:` format, chmod 600, refuses overwrite, no key printed. |
| 5. Smoke tests strict | **FIXED** | `smoke-test.sh` fails on any critical check (services, health, TLS, mounts, nginx, frontend, API JSON, clamdcheck, scheduler, queue). |
| 6. Backup dir outside git / cleanliness | **FIXED** | Default `/var/backups/taisartownhub`, 700, integrity checks, retention only when explicitly configured. `.deploy/` `.backups/` ignored. |
| 7. Production CORS cleanup | **FIXED** | Localhost origins removed from nginx CORS map; only `https://taisartownhub.com` and `https://www.taisartownhub.com`. |
| 8. Deployment safety | **FIXED (repo-side)** | Env/TLS/safety checks, backup before migrations, strict smoke, dangerous no-backup override explicit. |
| 9. TLS renewal & recovery lifecycle | **FIXED (repo-side)** | Added `tls-renew.sh` + `tls-lib.sh`: standalone renewal stops nginx, trap restores on EXIT/INT/TERM success/failure, validates cert/key/pubkey match/SANs/expiry, atomic install, preserves existing certs on failure, reloads only after valid install, fails visibly on restart/reload failure. Systemd timer/service provided; certbot.timer disable documented to avoid competing mechanisms. No DB migrations/app deploy triggered. **Live cert renewal NOT tested (no VPS/real renewal env).** |

## Runtime validation
- Docker/VPS runtime tests: **BLOCKED** (Docker not installed in this environment; no VPS provisioned).
- First-install/existing-install flow on real VPS: **NOT RUN**.
- TLS cert issuance on real DNS: **NOT RUN**.
- ClamAV clean/EICAR/unavailable runtime: **NOT RUN**.

## Important
- **Do not run `e591fed968816ef7221f2a422158ba263740090c` on production VPS as final deployment baseline.** Use the final corrected commit after this defect-closure pass is reviewed and runtime-validated.

## Final decision
**NOT READY — BLOCKERS REMAIN**