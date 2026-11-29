# FINAL DEPLOYMENT EXECUTION GUIDE

## Authoritative target
- Docker Compose on Hostinger VPS: `docker-compose.yml` + `deployment/hostinger-vps/`.
- Legacy native scripts are deprecated/guarded.

## Owner-only prerequisites
1. Provision Ubuntu 22.04/24.04 LTS VPS (>=4GB RAM recommended; validate actual usage). No agent purchase/billing/DNS action.
2. SSH keys, UFW 22/80/443 only, Fail2Ban, Docker official install.
3. DNS A records for `taisartownhub.com`, `www.taisartownhub.com`, `api.taisartownhub.com` -> VPS IP (owner action, only when ready).

## First install (exact sequence)
```bash
# On VPS, as root/deploy user after review
apt-get update && apt-get upgrade -y
apt-get install -y ca-certificates curl gnupg ufw fail2ban git
# Install Docker per official Docker docs (verify GPG fingerprint) - do not use unverified curl|bash

ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp && ufw allow 80/tcp && ufw allow 443/tcp
ufw enable

mkdir -p /opt/taisartownhub && cd /opt/taisartownhub
git clone https://github.com/mohsin-gohar/TaisarTownHub.git .
git checkout feat/agency-ui-repair-deploy
# pin reviewed SHA: git checkout <PINNED_SHA>

cp deployment/hostinger-vps/.env.example .env
chmod 600 .env
# Fill DB_ROOT_PASSWORD, DB_PASSWORD, REDIS_PASSWORD, MAIL_*, URLs, etc. Leave APP_KEY empty.
bash deployment/hostinger-vps/generate-app-key.sh
chmod 600 .env

# After DNS A records confirmed to this VPS:
snap install --classic certbot && ln -sf /snap/bin/certbot /usr/bin/certbot
bash deployment/hostinger-vps/tls-bootstrap.sh --email admin@taisartownhub.com --confirm-dns

bash deployment/hostinger-vps/preflight.sh
bash deployment/hostinger-vps/deploy.sh --pin <PINNED_SHA>
bash deployment/hostinger-vps/smoke-test.sh
```

## Redeployment
```bash
cd /opt/taisartownhub
bash deployment/hostinger-vps/deploy.sh --pin <NEW_REVIEWED_SHA>
```
Deploy will: validate env/TLS/safety invariants, build, start infra, wait health, backup before migrations, migrate once, start app services, wait health, run strict smoke tests.

## Backup/restore
- Backup (default outside repo): `bash deployment/hostinger-vps/backup.sh` -> `/var/backups/taisartownhub/<timestamp>/`
- Optional retention: set `BACKUP_RETENTION_DAYS` explicitly. No auto-delete by default.
- Restore (isolated test first): `bash deployment/hostinger-vps/restore.sh --backup-dir <dir> --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES`

## Rollback
- `bash deployment/hostinger-vps/rollback.sh --pin <PREVIOUS_SHA>`
- DB migrations are forward-only; verify schema compatibility. Never auto-rollback DB.

## Safety invariants
- No APP_KEY regeneration on redeploy.
- No `--skip-backup` default; dangerous override requires `--allow-no-backup-I-ACCEPT-DATA-LOSS-RISK`.
- `APP_DEBUG=false`, `VITE_PUBLIC_DEMO_DATA=false`, malware scan/fail-closed enabled.
- TLS certs required before nginx. No cert/key committed. No secrets printed.