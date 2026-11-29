# Hostinger VPS Install (Docker Compose)

## Prerequisites
- Hostinger VPS provisioned by owner (Ubuntu 22.04/24.04 LTS recommended).
- SSH key auth enabled; password SSH disabled after setup.
- Domain/DNS not changed until authorized cutover.
- At least 4 GB RAM recommended for MySQL+Redis+ClamAV+PHP-FPM+Node build (ClamAV signature DB and scanning can be memory intensive). Validate actual usage before production cutover.

## 1. OS baseline (as root/admin, reviewed manually)
```bash
apt-get update && apt-get upgrade -y
apt-get install -y ca-certificates curl gnupg ufw fail2ban git
```

## 2. Install Docker (official Docker repo)
Follow Docker's official Ubuntu install docs. Do **not** use unverified `curl | bash` installers. Verify Docker packages and GPG key fingerprint per Docker docs.

After install:
```bash
docker --version
docker compose version
```

## 3. Firewall
```bash
ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp
ufw allow 80/tcp
ufw allow 443/tcp
ufw enable
```
Do not expose MySQL 3306, Redis 6379, ClamAV 3310, or Docker daemon.

## 4. App directory
```bash
mkdir -p /opt/taisartownhub
chown root:root /opt/taisartownhub
cd /opt/taisartownhub
```

## 5. Clone repo at pinned commit
```bash
git clone https://github.com/mohsin-gohar/TaisarTownHub.git .
git checkout feat/agency-ui-repair-deploy
# For production, pin an explicit reviewed commit SHA:
# git checkout <PINNED_SHA>
```

## 6. Create environment file and APP_KEY
```bash
cp deployment/hostinger-vps/.env.example .env
chmod 600 .env
# Edit .env: fill DB_ROOT_PASSWORD, DB_PASSWORD, REDIS_PASSWORD, MAIL_*, etc.
# Leave APP_KEY empty on first install, then generate it:
bash deployment/hostinger-vps/generate-app-key.sh
chmod 600 .env
```
`generate-app-key.sh` uses a cryptographically secure random source, writes a Laravel-compatible `base64:` key, refuses to overwrite an existing non-empty `APP_KEY`, and does not print the key. **Never regenerate APP_KEY during routine redeploy.**

## 7. TLS certificates (required before Nginx starts)
`nginx/nginx.conf` expects `nginx/ssl/fullchain.pem` and `nginx/ssl/privkey.pem` (mounted into the nginx container).

**Owner action required first:** create/confirm DNS A records for `taisartownhub.com`, `www.taisartownhub.com`, and `api.taisartownhub.com` point to the VPS IP. Do not request certs until DNS is correct.

After DNS is confirmed and ports 80/443 are reachable:
```bash
# Install certbot if needed (official certbot instructions for Ubuntu)
sudo snap install --classic certbot
sudo ln -sf /snap/bin/certbot /usr/bin/certbot

# Bootstrap certs (script stops nginx if running, runs certbot standalone, installs certs)
sudo bash deployment/hostinger-vps/tls-bootstrap.sh --email admin@taisartownhub.com --confirm-dns
```

Cert files are copied to `nginx/ssl/` with safe permissions. Never commit certs/private keys.

**Renewal (reliable, single mechanism - systemd timer recommended):**
```bash
# Test renewal flow (dry-run requires port 80; stops/restores nginx safely)
sudo bash deployment/hostinger-vps/tls-renew.sh --dry-run

# Install systemd timer (do NOT also enable certbot.timer/cron for the same cert)
sudo cp deployment/hostinger-vps/systemd/taisartownhub-tls-renew.service /etc/systemd/system/
sudo cp deployment/hostinger-vps/systemd/taisartownhub-tls-renew.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now taisartownhub-tls-renew.timer
sudo systemctl list-timers --all | grep taisartownhub-tls-renew

# If certbot snap/apt timer exists, disable it to avoid competing renewals:
sudo systemctl disable --now certbot.timer 2>/dev/null || true
```
`tls-renew.sh` stops nginx for standalone renewal, restores nginx on EXIT/INT/TERM (success or failure), validates cert/key/SANs/expiry, installs atomically, reloads nginx only after valid install, and never runs app deployment/migrations.

## 8. Preflight and deploy
```bash
bash deployment/hostinger-vps/preflight.sh
bash deployment/hostinger-vps/deploy.sh --pin <PINNED_SHA>
```
Deploy validates env/TLS, builds images, starts mysql/redis/clamav, waits for health, takes a pre-migration backup, runs one-shot migrations, starts app services, waits for health, and runs strict smoke tests. It fails on any critical check.

## 9. Smoke test
```bash
bash deployment/hostinger-vps/smoke-test.sh
```

## 10. Backups
Default backup location: `/var/backups/taisartownhub` (outside git checkout, `700`).
```bash
sudo bash deployment/hostinger-vps/backup.sh
```
Schedule via cron/systemd timer. Configure `BACKUP_RETENTION_DAYS` only with an explicit retention policy; backups are not auto-deleted by default. Test restore on an isolated environment before relying on backups.
