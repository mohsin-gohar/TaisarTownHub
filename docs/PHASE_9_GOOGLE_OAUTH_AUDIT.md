# Phase 9.8 — Google OAuth Audit

Status: **VERIFIED** with mocked provider (real Google BLOCKED — no authorized test account)

## Scope inspected (full read)

`backend/app/Http/Controllers/Api/AuthController.php` lines 782-960; `backend/config/services.php`; `backend/tests/Feature/GoogleOAuthTest.php` (21 tests); `backend/routes/api_definitions.php` lines 63-65.

## Findings

| Severity | Finding | Evidence | Disposition |
|----------|---------|----------|-------------|
| — | Missing config → explicit 503 "Google Sign-In is not configured", not a fake redirect | `googleRedirect():784-789` | VERIFIED (`GoogleOAuthTest::test_redirect_reports_unconfigured_google_oauth`) |
| — | Per-tab nonce + SHA-256 hash binding; state stored in Cache with 10-min TTL | `googleRedirect():795-803` | VERIFIED |
| — | Callback validates state via `Cache::pull()` (single-use, replay-safe) before any provider call | `googleCallback():835-839` | VERIFIED (`test_state_cannot_be_replayed`, `test_callback_rejects_invalid_state_before_contacting_google`) |
| — | Provider errors/cancellations handled with explicit `google_error` redirect + nonce | lines 846-856 | VERIFIED |
| — | Email must be present and `email_verified` true | lines 858-863 | VERIFIED (`test_callback_rejects_unverified_google_email`, `test_callback_rejects_missing_google_email`) |
| — | Existing account link only by verified email; blocked/suspended/locked users rejected before mutation; audit logged | lines 868-897 | VERIFIED (multiple tests) |
| — | New users created with `status=pending`, random password, explicit email_verified stamp | lines 899-916 | VERIFIED |
| — | MFA users get a challenge instead of a token | lines 932-939 | VERIFIED |
| — | Token delivered via one-time exchange code (2-min TTL), then SPA rehydrates session | lines 943-949 + `/auth/google/exchange` | VERIFIED (`test_exchange_code_is_single_use`) |
| — | No production secrets hardcoded; config from env | `config/services.php` | VERIFIED |

## Tests

`GoogleOAuthTest` — 21 tests, all pass in full suite. `Phase9IntegrationsTest` adds:
- `test_google_callback_with_invalid_state_is_rejected_without_provider_call` — PASS
- `test_google_redirect_reports_disabled_when_credentials_missing` — PASS (503)

## Real provider verification

**BLOCKED** — no real Google OAuth client ID/secret or authorized test account. All tests mock Socialite. No real Google callback, token validation, or account-linking against Google was performed.
