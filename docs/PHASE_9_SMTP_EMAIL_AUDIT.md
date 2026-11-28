# Phase 9.1 — SMTP Delivery & Email Reliability Audit

Status: **PARTIALLY VERIFIED** (real SMTP BLOCKED — no authorized credentials)

## Scope inspected

- `backend/config/mail.php` — SMTP transport reads `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_URL`, `MAIL_SCHEME` from env; default mailer `env('MAIL_MAILER','log')`.
- `backend/app/Notifications/VerifyEmailLink.php`, `ResetPasswordLink.php`, `PasswordChangedNotification.php`, `SuspiciousLoginDetected.php` — all `implements ShouldQueue`.
- `backend/app/Mail/SavedSearchMatchesMail.php`
- `backend/app/Http/Controllers/Api/AuthController.php` — verification/password-reset dispatch.
- `backend/app/Console/Commands/SendSavedSearchAlerts.php` — queued-adjacent mail dispatch with failure handling.
- `.env` — `MAIL_MAILER=log`, no SMTP credentials.

## Findings

| Severity | Finding | Evidence | Disposition |
|----------|---------|----------|-------------|
| — | SMTP credentials read only from env; no hardcoded secrets | `config/mail.php` smtp block | VERIFIED |
| — | Missing config handled explicitly in OAuth (analogous explicit status pattern) | `AuthController::googleRedirect()` → 503 "not configured" | VERIFIED |
| — | `VerifyEmailLink` has `tries=3`, `timeout=60`, `backoff=[30,120,300]` | notification properties | VERIFIED |
| — | Alert command records per-search failures, reports them, and returns `self::FAILURE` — never silently success | `SendSavedSearchAlerts.php:80-101` | VERIFIED |
| — | Idempotency: `last_run_at` windows prevent duplicate saved-search mail | `SendSavedSearchAlerts.php:48-86` | VERIFIED |
| — | Links built from `app.frontend_url` with `urlencode()` | `VerifyEmailLink::toMail()`, `ResetPasswordLink::toMail()` | VERIFIED |
| P2 | Plain verification token is a public property on a queued notification → serialized into the database `jobs` payload until delivered. | `VerifyEmailLink.php:25` | DOCUMENTED — required for delivery; not left in logs/responses |
| P2 | Default mailer `log` means mail is written to logs, not delivered, unless explicitly configured. Health endpoint now reports `non_production_transport` for this state. | `HealthController` integrations block (Phase 9 fix) | FIXED_VISIBILITY |

## Tests

`Phase9IntegrationsTest`:
- `test_health_endpoint_reports_explicit_integration_status_without_secrets` — asserts mail driver/status present and no secrets/paths. **PASS**
- `test_queue_and_cache_use_configured_shared_friendly_drivers` — PASS
- `GoogleOAuthTest` (21 existing tests, mocked Socialite) — PASS in full suite.

## Real SMTP verification

**BLOCKED** — no authorized SMTP account/credentials available. No real email was sent. Fake/test transport only.
