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
# DB/Redis secrets must be >=20 chars, contain letters+digits, and be distinct.
# Leave APP_KEY empty on first install, then generate it:
bash deployment/hostinger-vps/generate-app-key.sh
chmod 600 .env
```
`generate-app-key.sh` uses a cryptographically secure random source, writes a Laravel-compatible `base64:` key, refuses to overwrite an existing non-empty `APP_KEY`, and does not print the key. **Never regenerate APP_KEY during routine redeploy.**

## 7. TLS certificates (required before Nginx starts)
`nginx/nginx.conf` expects certificates at `nginx/ssl/current/fullchain.pem` and
`nginx/ssl/current/privkey.pem` (the `nginx/ssl` directory is mounted read-only into the
nginx container at `/etc/nginx/ssl`). `current` is a symlink to a versioned release
under `nginx/ssl/releases/<release-id>/`; the gateway resolves it inside the container.

**Owner action required first:** create/confirm DNS A records for `taisartownhub.com`, `www.taisartownhub.com`, and `api.taisartownhub.com` point to the VPS IP. Do not request certs until DNS is correct.

After DNS is confirmed and ports 80/443 are reachable:
```bash
# Install certbot if needed (official certbot instructions for Ubuntu)
sudo snap install --classic certbot
sudo ln -sf /snap/bin/certbot /usr/bin/certbot

# Bootstrap certs (script stops nginx if running, runs certbot standalone, installs a release)
sudo bash deployment/hostinger-vps/tls-bootstrap.sh --email admin@taisartownhub.com --confirm-dns
```

Certificates are copied into a new release directory and validated as a pair
(public-key match, required SANs, expiry > 7 days) BEFORE one atomic `current`
symlink switch. Permissions are `700` on the release, `644` on the chain, `600`
on the key. Previous releases are retained; never delete the last known-good
release and never commit certs or private keys.

**Renewal (single mechanism — systemd timer recommended):**
```bash
# Dry-run: validates renewal but never replaces or modifies live certificate files
sudo bash deployment/hostinger-vps/tls-renew.sh --dry-run

# Install systemd timer (do NOT also enable certbot.timer/cron for the same cert)
sudo cp deployment/hostinger-vps/systemd/taisartownhub-tls-renew.service /etc/systemd/system/
sudo cp deployment/hostinger-vps/systemd/taisartownhub-tls-renew.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now taisartownhub-tls-renew.timer
systemctl list-timers taisartownhub-tls-renew.timer
systemctl status taisartownhub-tls-renew.service
journalctl -u taisartownhub-tls-renew.service -n 100 --no-pager

# If certbot snap/apt timer exists, disable it so it cannot compete:
sudo systemctl disable --now certbot.timer 2>/dev/null || true
```
`tls-renew.sh` records nginx's original state, stops it only when needed for the
standalone challenge, validates the renewed pair, installs a new release with one
atomic symlink switch, then starts/tests/reloads nginx. On any failure — including
INT/TERM and a failure AFTER the symlink switch (for example `sync`) — it restores
the previous release symlink and nginx's original state, and exits non-zero. The
"stopped by us" flag is cleared only after start, running-state check, `nginx -t`
and reload all succeed, so any later failure retries recovery. If nginx was
originally stopped, it is never accidentally started and no migration or full
deployment is run. No alerting mechanism is configured; monitor the timer/service
status and journal yourself.

## 8. Preflight and deploy
```bash
bash deployment/hostinger-vps/preflight.sh
bash deployment/hostinger-vps/deploy.sh --pin <PINNED_SHA>
```
Deploy validates env/TLS and the rendered Compose config (malware scan enabled and
fail-closed, `RUN_MIGRATIONS=false` on app containers), builds images, starts
mysql/redis/clamav, waits for health, takes a pre-migration backup, runs one-shot
migrations, starts app services, waits for health, and runs strict smoke tests.
It fails on any critical check.

## 9. Smoke test
```bash
bash deployment/hostinger-vps/smoke-test.sh
```
The smoke test requires healthy containers wherever a healthcheck exists and
verifies MySQL/Redis (including authenticated Redis), ClamAV readiness and real
EICAR detection, storage mounts, the TLS pair/SANs/expiry/permissions, nginx,
the API `"status":"healthy"` value with database connectivity, the queue worker
and the scheduler.

## 10. Backups and restore
Default backup location: `/var/backups/taisartownhub` (outside git checkout, `700`).
```bash
sudo bash deployment/hostinger-vps/backup.sh
```
Each backup verifies gzip/tar integrity and writes `SHA256SUMS`; permissions are
mandatory (`700` directories, `600` metadata/checksums). Schedule via
cron/systemd timer. Configure `BACKUP_RETENTION_DAYS` only with an explicit
retention policy; backups are not auto-deleted by default.

Restore is destructive and requires explicit confirmation. It validates the
checksums, archive integrity and backup `db_name` against the target before
stopping application services:
```bash
sudo bash deployment/hostinger-vps/restore.sh \
  --backup-dir /var/backups/taisartownhub/<timestamp> \
  --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES
```
Test restore on an isolated environment first. If a restore fails after services
were stopped, they remain stopped so the API cannot serve inconsistent data.

## 11. Code rollback
```bash
sudo bash deployment/hostinger-vps/rollback.sh --pin <PREVIOUS_REVIEWED_SHA>
```
Code rollback does **not** reverse database migrations. If the newer release
applied an irreversible migration, restore a verified database backup instead
and obtain explicit owner approval before proceeding.
