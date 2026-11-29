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
- `backup.sh` — MySQL + private vault + public storage backup.
- `restore.sh` — isolated restore procedure (explicit confirmation required).
- `smoke-test.sh` — post-deploy smoke checks.
- `rollback.sh` — rollback to previous pinned release.
- `tls-bootstrap.sh` — initial Let's Encrypt issuance (DNS-confirmed, safe nginx recovery).
- `tls-renew.sh` — reliable standalone renewal with nginx stop/restore trap, validation, atomic install.
- `tls-lib.sh` — shared TLS validation/install helpers.
- `systemd/` — `taisartownhub-tls-renew.service` + `.timer` (single renewal mechanism).

## Required owner actions (outside repo)
1. Provision Hostinger VPS (Ubuntu LTS), SSH key auth, firewall.
2. Point DNS A records to VPS IP only when ready for cutover.
3. Provide production secrets via secure `.env` file on server (chmod 600), never in Git.
4. Authorize live deployment/cutover separately.
