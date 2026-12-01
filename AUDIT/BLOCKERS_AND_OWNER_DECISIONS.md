# Blockers and Owner Decisions

**Date:** 2026-12-01

## Deployment / Environment
- **No production deployment authorization.** Do not push/deploy/change Hostinger/VPS/DNS/TLS/production DB without explicit owner authorization and verified backup.
- **Hostinger shared hosting constraints:** Premium shared hosting may serve static frontend; full Laravel SaaS (queues, Redis, scheduler, ClamAV, private storage, long-running workers) requires compatible VPS/provisioned backend. Do not claim complete SaaS on shared hosting.
- **Hostinger access/credentials not available in environment.** Live 403/API-prefix/auto-deploy diagnosis cannot be completed without authorized access.

## Authentication / Clerk
- **Clerk production enablement blocked pending owner configuration:** Clerk keys, issuer/JWKS URL, authorized parties, webhook signing secret, dashboard/app config, and production approval required. `CLERK_AUTH_ENABLED=false` and production guard remain.
- **Clerk route wiring gap:** `AuthenticateClerkOrSanctum` is not applied to normal authenticated API routes (most use `auth:sanctum`). Product/architecture decision needed: migrate routes to dual-auth middleware, or maintain Sanctum token exchange flow; implement and test before claiming Clerk-ready.

## Business / Legal / Data
- **Payment model discrepancy:** Stripe/Flutterwave subscription billing code exists in repo; older notes mention cash-only. Confirm current approved business rule: cash-only property transactions vs active agency subscription billing. Do not remove features without approval.
- **Privacy policy owner confirmations:** legal entity/controller, retention periods, hosting/processing regions, active third-party processors, account deletion/privacy request workflow, children/legal wording, DPO/privacy contact.
- **Authoritative phase→sector mappings:** do not invent mappings; owner/data-source confirmation required before seeding.

## Verification gaps
- Full backend suite not completed in this pass (background run).
- No browser Playwright/E2E, Docker CI, backup/restore drill, or live smoke tests executed in this pass.
- 100% file-by-file read coverage not achieved.
