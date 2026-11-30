# Hostinger VPS — Authoritative Docker Compose Deployment

This directory is the **authoritative** production deployment workflow for TaisarTownHub on a Hostinger VPS (Ubuntu LTS).

## Architecture decision
- **Authoritative:** Docker Compose stack in repository root (`docker-compose.yml`) with per-service Dockerfiles.
- **Not authoritative:** legacy native host install scripts under `deployment/scripts/` (deprecated/guarded). Do not use them for normal VPS deployments.
- **Hostinger Premium shared hosting:** can host the static React frontend only. It is **not** a full-stack production target for Laravel API + MySQL + Redis + ClamAV + workers + scheduler + private vault.

## Stack (Docker Compose)
- MySQL 8.4 (`mysql`) — private, persistent volume
- Redis 7 (`redis`) — private, auth required, persistent volume
- ClamAV (`clamav`) — private, persistent signature DB, INSTREAM scanning
- Migrate (`migrate`) — one-shot `php artisan migrate --force`
- Backend (`backend`) — PHP-FPM Laravel API, scalable replicas
- Frontend (`frontend`) — built Vite SPA served by Nginx
- Nginx (`nginx`) — public TLS gateway/reverse proxy
- Worker (`worker`) — `queue:work` on Redis
- Scheduler (`scheduler`) — `schedule:work`

## What this workflow does NOT do
- No VPS purchase/upgrade/billing access.
- No DNS changes.
- No live production cutover without explicit owner authorization.
- No production DB reset/wipe/fresh.
- No APP_KEY regeneration on routine redeploy.
- No disabling malware scanning/fail-closed.

## Files
- `INSTALL.md` — first-time VPS install.
- `ENVIRONMENT.md` — env vars, secrets, permissions.
- `preflight.sh` — checks before install/deploy.
- `deploy.sh` — idempotent deployment (build, backup, migrate, start, health checks).
- `backup.sh` — MySQL + private vault + public storage backup with mandatory
  permissions, gzip/tar integrity and SHA-256 checksums.
- `restore.sh` — validates checksums/archives/metadata/target DB, then restores
  with explicit confirmation; failures leave application services stopped.
- `smoke-test.sh` — post-deploy smoke checks.
- `rollback.sh` — rollback to previous pinned release.
- `tls-bootstrap.sh` — initial Let's Encrypt issuance (DNS-confirmed, safe nginx recovery).
- `tls-renew.sh` — standalone renewal with nginx stop/restore trap, pair validation, release install.
- `tls-lib.sh` — shared validation helpers + versioned release install with ONE atomic symlink switch.
- `tests/tls-failure-injection.sh` — mocked failure-injection suite (131 checks:
  128 pass, 3 POSIX-mode skips on Windows; 0 failures).
- `systemd/` — `taisartownhub-tls-renew.service` + `.timer` (single renewal mechanism).

## Certificate layout
```
nginx/ssl/releases/<release-id>/fullchain.pem   (644)
nginx/ssl/releases/<release-id>/privkey.pem     (600, same release as chain)
nginx/ssl/current -> releases/<release-id>      (ONE atomic symlink switch)
```
Nginx reads `/etc/nginx/ssl/current/{fullchain,privkey}.pem` (directory bind mount).
Previous releases are kept for rollback; a failed start/reload restores the prior
symlink and nginx's original running/stopped state. The "stopped by us" flag is
cleared only after start + running check + `nginx -t` + reload all succeed, so a
post-switch failure (including `sync`) remains rollback-recoverable. INTERRUPT/TERM
also trigger recovery. Dry-run never replaces live certificates. No alerting is
configured — check the timer and journal explicitly.

## Required owner actions (outside repo)
1. Provision Hostinger VPS (Ubuntu LTS), SSH key auth, firewall.
2. Point DNS A records to VPS IP only when ready for cutover.
3. Provide production secrets via secure `.env` file on server (chmod 600), never in Git.
4. Authorize live deployment/cutover separately.
