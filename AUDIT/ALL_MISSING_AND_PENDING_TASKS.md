# All Missing and Pending Tasks

**Date:** 2026-12-01

## P0/P1
- [ ] Complete full backend test suite on MySQL 8 and fix any failures (background run not completed in this pass).
- [ ] Wire Clerk dual-auth strategy for normal authenticated API routes (currently most routes are auth:sanctum only) or document/implement approved token-exchange architecture; add tests.
- [ ] Verify/implement Clerk end-to-end flows: login, register, account linking, unlinked identity handling, provisioning, RBAC mapping, JWT issuer/azp/JWKS rotation, logout, session refresh, Sanctum fallback, webhook idempotency/retry.
- [ ] Run and fix Playwright Chromium/Firefox/WebKit E2E as required.
- [ ] Run Docker CI, backup/restore drill, and full-stack integration; fix confirmed failures.
- [ ] Resolve payment model discrepancy (cash-only property transactions vs Stripe/Flutterwave subscription billing) with owner confirmation.

## P2
- [ ] Complete 100% file-by-file ledger (1639 eligible files; only partial inspected).
- [ ] Full RBAC/tenant isolation matrix across every resource and role.
- [ ] Full API contract/OpenAPI reconciliation against actual routes.
- [ ] Full security review: IDOR, uploads/downloads, SSRF, XSS, dependency CVEs, secrets scan.
- [ ] Database migration upgrade/rollback/representative-data testing.
- [ ] Browser responsive/a11y verification for all public and admin pages.
- [ ] Production deployment prep: Hostinger/VPS decision, env/credentials, backup, smoke tests.

## Owner decisions required
- Clerk keys/config/production enablement.
- Business rule for Stripe/Flutterwave.
- Privacy legal entity/retention/DPO/hosting/processors.
- Authoritative phase→sector mappings.
- Deployment authorization and target environment.
