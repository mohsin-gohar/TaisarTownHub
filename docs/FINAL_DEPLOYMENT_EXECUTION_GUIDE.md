# FINAL DEPLOYMENT EXECUTION GUIDE

## Authoritative target
- **Hostinger VPS + Docker Compose** (`docker-compose.yml`, `deployment/hostinger-vps/`).
- Legacy native scripts in `deployment/scripts/` are deprecated/guarded and not authoritative.

## Not performed (owner/VPS required)
- No VPS purchase/upgrade, no billing access, no DNS change, no live cutover, no live prod migration, no APP_KEY rotation.

## Owner prerequisites
1. Provision Hostinger VPS (Ubuntu 22.04/24.04 LTS). Recommended >=4GB RAM for ClamAV+MySQL+Redis+PHP; validate actual usage.
2. SSH key auth, disable password SSH, configure UFW (22/80/443 only), Fail2Ban.
3. Install Docker from official Docker repo (verify GPG fingerprint; no unverified curl|bash).
4. Create `/opt/taisartownhub`, clone repo, checkout reviewed pinned commit SHA.
5. Create root `.env` from `deployment/hostinger-vps/.env.example`; `chmod 600`; fill required secrets. Generate APP_KEY once, preserve it.
6. Configure TLS certs for `taisartownhub.com` and `api.taisartownhub.com` mounted to `nginx/nginx.conf` expected paths.

## Deployment commands (on VPS, after review)
```bash
cd /opt/taisartownhub
bash deployment/hostinger-vps/preflight.sh
bash deployment/hostinger-vps/deploy.sh --pin <REVIEWED_SHA>
bash deployment/hostinger-vps/smoke-test.sh
```

## Backup/restore
- Backup: `bash deployment/hostinger-vps/backup.sh`
- Restore (isolated/test first): `bash deployment/hostinger-vps/restore.sh --backup-dir <dir> --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES`
- Never run restore against production without explicit owner approval and tested backup.

## Rollback
- `bash deployment/hostinger-vps/rollback.sh --pin <PREVIOUS_SHA>`
- DB migrations are forward-only; confirm schema compatibility before code rollback.

## DNS (owner action only when authorized)
- `taisartownhub.com` A -> VPS IP
- `api.taisartownhub.com` A -> VPS IP
- Do not change DNS until VPS is healthy and owner authorizes cutover.

## Security invariants
- `APP_DEBUG=false`, `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `VITE_PUBLIC_DEMO_DATA=false`.
- No MySQL/Redis/ClamAV public ports. No Docker daemon exposed. No secrets in Git/logs.