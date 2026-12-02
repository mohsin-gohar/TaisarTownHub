# Hostinger VPS — STAGING (production-mode parity)

This package prepares a **staging** environment for TaisarTownHub on a Hostinger
VPS. It does **not** create infrastructure, change DNS, or deploy production.
All domains below are placeholders; substitute reserved staging hostnames you
own. Nothing here authorizes a production cutover.

> Status of the actual staging run: **BLOCKED** until an owner authorizes a
> separate Hostinger VPS, provides DNS + TLS + secrets, and approves staging
> acceptance. No staging host has been provisioned in this work.

## 1. Architecture

Same Docker Compose stack as production (`docker-compose.yml`, repository root):

- MySQL 8.4 (`mysql`) — separate staging database + volume
- Redis 7 (`redis`) — separate staging instance + auth
- ClamAV (`clamav`) — fail-closed INSTREAM scanning
- `migrate` one-shot, `backend` (PHP-FPM), `frontend` (Vite SPA on Nginx),
  `nginx` (TLS gateway, host 80/443), `worker`, `scheduler`

**Production-mode parity:** staging runs `APP_ENV=production`, `APP_DEBUG=false`
so staging behavior matches production. It is "staging" only by separate host,
separate data, separate secrets, and separate (non-production) hostnames — not
by a different `APP_ENV`.

## 2. Separate Docker host (required)

Staging **must run on a separate Docker host / VPS** from production.

Reason: `docker-compose.yml` uses **fixed `container_name` values**
(`taisartownhub-mysql`, `taisartownhub-redis`, `taisartownhub-clamav`,
`taisartownhub-frontend`, `taisartownhub-nginx`, `taisartownhub-worker`, ...)
and binds **host ports 80/443** for the `nginx` gateway. Two stacks on one host
collide on container names, ports, and Docker volumes. A `docker compose -p`
project name alone does **not** isolate these. See checkpoint note: "Staging
must run on a separate Docker host/VPS because docker-compose.yml still has
fixed container_name values and host ports 80/443."

Separation checklist (all distinct from production):

- [ ] Separate Hostinger VPS / separate Docker daemon + host
- [ ] Separate Docker volumes (mysql, redis, private storage, public, clamav)
- [ ] Separate MySQL **database** + separate DB/root credentials
- [ ] Separate Redis instance (or separate password + DB number; prefer separate host)
- [ ] Separate `APP_KEY` (never reuse production `APP_KEY`)
- [ ] Separate backup root (e.g. `/var/backups/taisartownhub-staging`, **not**
      `/var/backups/taisartownhub`)
- [ ] Separate TLS certificate for staging hostnames (not production certs)
- [ ] Separate `.env` on the staging host, `chmod 600`, never committed

## 3. Sizing rationale

Staging is not smaller-than-production parity for the goal of validating a
realistic production deployment; it **can** be sized down because it serves no
production traffic. Recommendation (validate with `docker stats` before
approval; do not assert actual capacity without measurement):

| Component | Production guidance (see `INSTALL.md`) | Staging recommendation |
|---|---|---|
| RAM | >=4 GB (ClamAV + MySQL + Redis + PHP-FPM + Node build) | >=4 GB preferred; 2 GB only for smoke-only staging (document deviation) |
| CPU | enough for concurrent queue workers | 1-2 vCPU |
| Disk | >=10 GB free + backup headroom | >=20 GB free (DB + private vault + ClamAV sig DB + backups) |
| ClamAV signature DB | persistent volume; updated signatures | same requirement; not optional |

The production preflight warns `<3.5GB`. Staging should keep **>=4 GB** for
true parity. Any smaller staging host must be explicitly marked
"smoke-only, not production-representative."

## 4. Staging hostnames (placeholders)

Reserve your own non-production subdomains; do **not** point production
apex/www at staging. Suggested (replace `taisartownhub.com` with your domain
and reserve `*-staging` names):

- Frontend/SPA: `https://staging.taisartownhub.com`
- API backend: `https://staging-api.taisartownhub.com`
- (alternative: `https://app.staging.example.com` + `https://api.staging.example.com`)

Staging preflight **rejects** production domains
(`taisartownhub.com`, `www.taisartownhub.com`, `api.taisartownhub.com`) and
non-HTTPS/localhost origins.

## 5. Environment checklist

Copy `deployment/hostinger-vps/staging.env.example` to the staging host repo
root as `.env`, `chmod 600`, fill secrets. See `ENVIRONMENT.md` for full var
reference. Required/strongly recommended:

Core:
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `VITE_PUBLIC_DEMO_DATA=false`
- [ ] `APP_KEY=base64:...` (32-byte; `bash deployment/hostinger-vps/generate-app-key.sh`; **not** production key; never rotate casually)
- [ ] `APP_URL=https://staging-api...`, `FRONTEND_URL=https://staging...`,
      `VITE_API_URL=<APP_URL>/api`, `VITE_SITE_URL=<FRONTEND_URL>`
- [ ] `CORS_ALLOWED_ORIGINS=https://staging...` (staging only, https, no wildcard/localhost)
- [ ] `SANCTUM_STATEFUL_DOMAINS=staging...`

Database / cache:
- [ ] `DB_DATABASE=taisartownhub_staging`, `DB_USERNAME`, `DB_PASSWORD`,
      `DB_ROOT_PASSWORD` (>=20 chars, letters+digit, distinct, not weak/default)
- [ ] `REDIS_PASSWORD` (>=20 chars, distinct; Redis not publicly exposed)
- [ ] DB/Redis/`APP_KEY`/backup all separate from production

Mail (staging must NOT send real email):
- [ ] `MAIL_*` point to a non-production sink/catch-all; `MAIL_FROM_ADDRESS=noreply-staging@...`

Malware (never disable):
- [ ] `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`,
      `MALWARE_SCANNER=clamav`, `CLAMD_SOCKET=clamav:3310` (as rendered by compose)

Clerk (additive to Sanctum; default OFF):
- [ ] `CLERK_AUTH_ENABLED=false`, `CLERK_ALLOW_PRODUCTION=false`
- [ ] Leave `CLERK_*` blank unless running a staging Clerk acceptance test
- [ ] If testing Clerk on staging, use a **Clerk staging instance** (not
      production keys); `CLERK_SECRET_KEY`, `CLERK_PUBLISHABLE_KEY`,
      `CLERK_JWT_ISSUER`, `CLERK_JWKS_URL`, `CLERK_AUTHORIZED_PARTIES`,
      `CLERK_WEBHOOK_SIGNING_SECRET` set from Clerk; `VITE_CLERK_PUBLISHABLE_KEY`
      baked at build time. Clerk remains **PENDING APPROVAL**; see
      `backend/docs/clerk/` and `AUDIT/ALL_MISSING_AND_PENDING_TASKS.md`.

Payments (leave blank on staging unless explicitly testing; owner-approved payment model pending):
- [ ] `STRIPE_*` / `FLUTTERWAVE_*` blank or sandbox keys; never production keys
- [ ] Payment code is preserved pending owner-approved payment model; do not
      enable production payments on staging.

## 6. Secrets

- Secrets live only in the staging host `.env` (`chmod 600`, owner-readable),
  never in Git, never in CI logs, never printed by scripts. `preflight` /
  `staging-preflight.sh` print key names only, never values.
- Generate strong DB/Redis secrets (>=20 chars, letters+digits, distinct).
- `APP_KEY` is separate from production; `generate-app-key.sh` refuses to
  overwrite an existing non-empty key and does not print it.
- TLS private key `nginx/ssl/current/privkey.pem` is `600`; never committed.
- Rotate staging secrets independently of production.

## 7. DNS + TLS

1. Reserve staging hostnames; **owner** creates A/AAAA records pointing to the
   **staging** VPS IP only when ready. Do **not** change production DNS.
2. Open firewall 22/80/443 only; never expose MySQL 3306, Redis 6379, ClamAV
   3310, or the Docker socket.
3. Confirm staging DNS resolves before requesting certs.
4. Issue staging TLS with the existing mechanism:
   ```bash
   sudo bash deployment/hostinger-vps/tls-bootstrap.sh \
     --email admin@staging.example.com --confirm-dns
   ```
   The script issues for the configured staging hosts, installs a versioned
   release + atomic `current` symlink, validates pair/SANs/expiry, and recovers
   on failure. Production host list in `tls-bootstrap.sh`/`tls-lib.sh` may need
   staging hosts added by the owner; do not issue production certs for staging.
5. Renewal uses the single `tls-renew.sh` + systemd timer mechanism
   (`systemd/taisartownhub-tls-renew.*`). No alerting is configured upstream;
   monitor the timer/journal (see section 10). **No alerting is fabricated.**

## 8. Migrations

- Separate staging DB; never run staging migrations against production.
- `deploy.sh` runs a **pre-migration backup**, then one-shot
  `php artisan migrate --force` in the `migrate` service; app/worker containers
  run with `RUN_MIGRATIONS=false`.
- Back up before migrating; test restore on an isolated copy first. Migration
  rollback is not automatic — see section 9.
- Never `migrate:fresh`/`db:wipe` on staging if you need to keep staging data;
  and **never** against production.

## 9. Backup / restore / rollback

Use existing scripts on the **staging** host with a **separate backup root**:

```bash
sudo bash deployment/hostinger-vps/backup.sh            # MySQL + vault + public + SHA256SUMS
sudo bash deployment/hostinger-vps/restore.sh \
  --backup-dir /var/backups/taisartownhub-staging/<timestamp> \
  --confirm OVERWRITE_TARGET_DATABASE_AND_VOLUMES
sudo bash deployment/hostinger-vps/rollback.sh --pin <PREVIOUS_REVIEWED_SHA>
```

- Backups verify gzip/tar integrity + `SHA256SUMS`, mandatory `700`/`600`
  perms. Schedule via cron/systemd. `BACKUP_RETENTION_DAYS` only with explicit
  retention policy; nothing auto-deletes by default.
- Restore validates checksums + target DB name; **destructive**, requires
  explicit confirmation; test restore on an isolated environment first; on
  failure application services remain stopped.
- **Code rollback does NOT reverse DB migrations.** If a newer release applied
  an irreversible migration, restore a verified backup + get explicit owner
  approval. Preserve payment code; do not invent migration reversibility.
- **No `git reset --hard`, `git clean`, force-push, branch deletion, or
  `restore.sh` against production backups on staging.**

## 10. Preflight + smoke + monitoring

Preflight (staging-specific; production `preflight.sh` hard-requires production
domains and cannot be used for staging):
```bash
bash deployment/hostinger-vps/staging-preflight.sh
```
Checks production-mode parity, `.env` `600`, strong distinct secrets, staging
hostnames (no production domain), staging CORS, separate DB/Redis, Clerk
default-off, TLS pair/expiry/perms, rendered `docker compose config`
(fail-closed malware, `RUN_MIGRATIONS=false`, `APP_DEBUG=false`), Docker present.

Deploy + smoke (review `deploy.sh` before running; pin a reviewed SHA):
```bash
bash deployment/hostinger-vps/deploy.sh --pin <PINNED_SHA>
bash deployment/hostinger-vps/smoke-test.sh
```
`smoke-test.sh` verifies healthy containers, MySQL/Redis (+auth), ClamAV
readiness + **real EICAR detection**, storage mounts, TLS, nginx, API
`"status":"healthy"` + DB connectivity, worker, scheduler. On staging, smoke
tests run against **staging hostnames**; no production data is touched. Real
EICAR on staging is safe (scanner rejects it; nothing is delivered to users).

Monitoring (no external alerting is provisioned; nothing is fabricated):
- `docker compose ps` + container `healthcheck` status
- `docker compose logs -f backend worker scheduler nginx`
- `journalctl -u taisartownhub-tls-renew.service` + `systemctl list-timers`
- backend health endpoint `/api/health` returning `"status":"healthy"`
- queue worker + scheduler running; ClamAV `clamd` reachable
- disk usage (DB + private vault + ClamAV sigs + backups); `BACKUP_*` last run
- **Owner decision:** wire external monitoring/alerting (e.g. uptime + error
  tracking `SENTRY_DSN`) before relying on staging; currently NOT TESTED.

## 11. Clerk on staging (PENDING APPROVAL)

Clerk is additive to Sanctum and **disabled by default**. Staging keeps
`CLERK_AUTH_ENABLED=false`, `CLERK_ALLOW_PRODUCTION=false`. Full Clerk backend
+ frontend tests exist locally (`ClerkAuthTest`, `ClerkWebhookTest`,
`clerk.test.ts`) but **live Clerk staging acceptance (sign-in/up/logout,
email verification, password recovery, JWKS rotation, webhook retry,
RBAC/tenant isolation, identity linking) is PENDING APPROVAL and NOT TESTED
against a real Clerk instance**. See `backend/docs/clerk/`.

## 12. What this package does NOT do

- No VPS purchase/upgrade/billing access; no DNS changes; no production cutover.
- No production DB/Redis/`APP_KEY`/secret reuse on staging.
- No disabling malware scanning / fail-closed; no `RUN_MIGRATIONS` on app containers.
- No `migrate:fresh`/`db:wipe`; no reset/clean/force-push; no branch deletion.
- No production Clerk enablement; no invented payment/Sector 88/legal facts or
  Super Admin identities; no fabricated readiness or evidence.

## References

- `README.md`, `INSTALL.md`, `ENVIRONMENT.md`, `preflight.sh`, `deploy.sh`,
  `backup.sh`, `restore.sh`, `rollback.sh`, `smoke-test.sh`, `tls-bootstrap.sh`,
  `tls-renew.sh`, `tls-lib.sh`, `generate-app-key.sh`, `systemd/`
- `staging.env.example`, `staging-preflight.sh`
- Root `docker-compose.yml`, `.env.example` (Clerk/staging vars now threaded)
