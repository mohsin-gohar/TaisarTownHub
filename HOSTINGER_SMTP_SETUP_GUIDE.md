# Hostinger SMTP Setup Guide — TaisarTownHub

**Date:** 2026-12-03  
**Scope:** Repository inspection + safe Hostinger SMTP activation instructions. **No production `.env` modified. No secrets displayed.**

## Status legend

- **Completed** — implemented in repository.
- **Verified locally** — exercised in local/simulated tests; not production.
- **Verified on production** — confirmed on live Hostinger production with evidence.
- **Requires credentials** — needs secret/config values not available here.
- **Requires manual dashboard action** — needs Hostinger/admin UI action.
- **Requires external service** — depends on email/Hostinger service.
- **Blocked by hosting limitations** — current hosting cannot satisfy it as-is.

## 1. Current verified state

| Item | Evidence | Status |
|---|---|---|
| Mail config exists | `backend/config/mail.php`: default `env('MAIL_MAILER','log')`; SMTP uses `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_EHLO_DOMAIN`; from `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. | Completed |
| `.env.example` template | Contains `MAIL_MAILER=smtp`, `MAIL_SCHEME=tls`, `MAIL_HOST`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS="noreply@taisartownhub.com"`, `MAIL_FROM_NAME="${APP_NAME}"`. **Hostinger SSL often uses 465/smtps; confirm in Hostinger mailbox settings.** | Completed |
| Live production health | `GET https://taisartownhub.com/api/health` on 2026-12-03 returned `mail.driver=log`, `status=non_production_transport`. | Verified on production (current blocker) |
| Actual email delivery | No registration verification, password reset, or queued notification delivery evidence captured. | **Requires manual dashboard action; Requires credentials** |
| Mailbox | Prior context: `noreply@taisartownhub.com` created in Hostinger; password not available here. | Requires credentials |

## 2. Required .env variables (server-side only)

**Update only `MAIL_*` values below. Preserve all unrelated `.env` values, especially `APP_KEY`, `DB_*`, `QUEUE_*`, `CACHE_*`, `MALWARE_*`, `FILE_VAULT_*`, R2, Sanctum, CORS, session.**

```env
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=noreply@taisartownhub.com
MAIL_PASSWORD=<mailbox-password>
MAIL_FROM_ADDRESS=noreply@taisartownhub.com
MAIL_FROM_NAME="TaisarTownHub"
```

Notes:
- Use the exact mailbox password from Hostinger. **Never display, log, commit, or paste it.** **Requires credentials**.
- If Hostinger provides TLS/587 for this mailbox, use `MAIL_SCHEME=tls` and `MAIL_PORT=587` per Hostinger's documented settings. Do not guess; confirm in hPanel.
- `MAIL_EHLO_DOMAIN` is optional; default derives from `APP_URL`.

## 3. Safe Hostinger activation steps

1. **Backup `.env` first** (server-side, `chmod 600` copy outside web root/backup location). Do not overwrite `.env` blindly. **Requires manual dashboard action**.
2. In Hostinger hPanel, confirm `noreply@taisartownhub.com` mailbox is active and obtain/reset password securely. **Requires manual dashboard action; Requires credentials**.
3. Edit production `.env` and update only `MAIL_*` keys listed above. Preserve all other lines unchanged.
4. Rebuild config cache:

```bash
cd /home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend
php artisan config:clear
php artisan config:cache
php artisan optimize
php artisan queue:restart
```

5. Verify health endpoint reports SMTP (not log):

```bash
curl -sS https://taisartownhub.com/api/health
```

Expected: `integrations.mail.driver` is `smtp` (or non-log production transport as reported by app health) and status not `non_production_transport`.

6. Verify app readiness:

```bash
php artisan app:production-check
```

## 4. Actual delivery tests (required)

Do not claim SMTP fixed until real delivery evidence exists. **Requires manual dashboard action; Requires credentials**.

| Test | How | Expected evidence | Status |
|---|---|---|---|
| Basic SMTP send | Use authorized test recipient/mailbox and existing safe mail path or tinker/artisan test only if approved; capture timestamp and sanitized result. | Email received in inbox; no secret in logs. | Requires credentials |
| Registration verification | Register/trigger verification for an authorized test account. | Verification email received; link works on production frontend; account verifies. | Requires credentials |
| Password reset | Trigger forgot-password for authorized test account. | Reset email received; reset flow completes. | Requires credentials |
| Queued notification/mail | Dispatch harmless queued mail/notification through database queue and run queue worker/cron cycle. | Job leaves `jobs`, no `failed_jobs`, email delivered. | Requires credentials; Requires manual dashboard action |

Check sanitized logs if failure:

```bash
tail -n 200 storage/logs/laravel.log
php artisan queue:failed
```

Do not expose SMTP password or full message bodies containing secrets.

## 5. Rollback

If delivery fails, restore previous `.env` backup (server-side) and rebuild cache:

```bash
php artisan config:clear
php artisan config:cache
php artisan queue:restart
```

Do not leave partial secret values in files/chat. Keep `mail.driver=log` only as a temporary non-production state; production readiness remains blocked until real SMTP is verified.

## 6. Blockers

| Blocker | Status |
|---|---|
| Hostinger mailbox password / access | Requires credentials; Requires manual dashboard action |
| Production `.env` edit authorization | Requires manual dashboard action |
| Actual delivery evidence | Requires manual dashboard action; Requires credentials |
| Queued mail depends on queue/cron working | Requires manual dashboard action |
