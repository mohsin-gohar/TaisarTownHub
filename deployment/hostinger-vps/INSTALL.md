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

## 6. Create environment file
```bash
cp deployment/hostinger-vps/.env.vps.example .env   # if provided; otherwise create manually
chmod 600 .env
```
Fill required values from `ENVIRONMENT.md`. Generate `APP_KEY` once and preserve it.

## 7. TLS certificates
`nginx/nginx.conf` expects `/etc/nginx/ssl/fullchain.pem` and `privkey.pem` mounted into the nginx container. Use Let's Encrypt/certbot on the host and mount certs, or use an ACME companion. Do not change live DNS before owner authorization.

## 8. Preflight and deploy
```bash
bash deployment/hostinger-vps/preflight.sh
bash deployment/hostinger-vps/deploy.sh --pin <PINNED_SHA>
```

## 9. Smoke test
```bash
bash deployment/hostinger-vps/smoke-test.sh
```

## 10. Backups
Schedule `backup.sh` via cron/systemd timer. Test restore on isolated environment.
