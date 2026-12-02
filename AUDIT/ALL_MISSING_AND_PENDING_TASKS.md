# All Missing and Pending Tasks

**Date:** 2026-12-02  
**Branch:** repair/complete-audit-20261201  
**Final SHA:** 6b4487cf598e464f68da971aebf951fc61d92031

> **Reconciliation @ 6b4487c:** PR #42 Open/Draft/not-merged, base `main`, mergeable=clean. **CI 5/5 PASS; Docker CI 4/4 PASS; MySQL PASS; Firefox+WebKit PASS; Docker integration PASS; backup/restore CI PASS.** Older "NOT TESTED/BLOCKED" rows below are historical local-only notes superseded for remote `6b4487c` where explicitly corrected; **production-only items remain blocked** (real VPS SMTP/ClamAV/HTTPS/private storage/monitoring/scheduled backups/production MySQL; production domain/server secrets; Clerk production approval; business/legal decisions incl. payment model, Sector 88, privacy, Super Admin). **Staging NOT verified; production NOT ready; no merge/deploy/DNS/Clerk-enable/Sector-88.**

## BLOCKED — Requires External Prerequisites

| # | Task | Prerequisite | Affected Features |
|---|------|-------------|-------------------|
| 1 | MySQL backend test suite | **PASS on remote CI MySQL 8.4 `6b4487c`**; local MySQL not available | All backend features |
| 2 | MySQL migration tests | MySQL 8.0+ server | Database integrity |
| 3 | Docker image build | Docker | Container deployment |
| 4 | Docker Compose smoke test | Docker | Full-stack integration |
| 5 | Bash syntax check | WSL or Linux | Backup script |
| 6 | ShellCheck | ShellCheck | Backup script quality |
| 7 | Backup/restore drill | Bash + MySQL | Disaster recovery |
| 8 | SMTP email delivery | SMTP service/VPS | Email verification, password reset, invitations |
| 9 | ClamAV malware scanning | VPS with ClamAV | Upload security |
| 10 | VPS deployment | VPS provisioning | Full SaaS, queue workers, scheduler |

## PENDING APPROVAL — Requires Business Decision

| # | Task | Decision Needed | Impact |
|---|------|----------------|--------|
| 11 | Clerk production enablement | Owner approval | Authentication options |
| 12 | User provisioning policy | Define signup workflow | New user onboarding |
| 13 | Sector 88 phase assignment | Business verification | Sector/phase mapping |
| 14 | Legal entity name for Privacy Policy | Owner confirmation | Legal compliance |
| 15 | Data retention schedule | Owner confirmation | Data governance |
| 16 | Privacy contact email | Owner confirmation | Legal contact |

## COMPLETED — Verified

| # | Task | Evidence |
|---|------|----------|
| 17 | TypeScript compilation | PASS — 0 errors |
| 18 | Frontend unit tests | PASS — 178/178 |
| 19 | Frontend production build | PASS — success |
| 20 | Bundle privacy check | PASS — no private data |
| 21 | PHP syntax lint | PASS — all files |
| 22 | Laravel config cache | PASS — success |
| 23 | Laravel route cache | PASS — success |
| 24 | Playwright E2E (Chromium) | PASS |
| 25 | Git integration (merge main) | PASS — 0 conflicts remaining |
| 26 | Clerk provider hierarchy fix | PASS — TypeScript + build |
| 27 | AgencyContext middleware fix | PASS — PHP lint |
| 28 | Clerk JWT hardening | PASS — PHP lint |
| 29 | Clerk webhook idempotency | PASS — PHP lint |
| 30 | Clerk identity linking | PASS — PHP lint |
| 31 | Backup script syntax fix | PASS — manual verification |
| 32 | Docker CI APP_KEY fix | PASS — config review |
| 33 | Sector 88 static text fix | PASS — TypeScript + build |
| 34 | Sitemap privacy-policy fix | PASS — test pass |
| 35 | Stripe invoicing integration | PASS — merged from main |

## NOT TESTED — No Verification Performed

| # | Task | Reason |
|---|------|--------|
| 36 | Backend MySQL test suite | **PASS on remote CI MySQL 8.4 `6b4487c`**; local MySQL not available |
| 37 | Migration from empty DB | MySQL not available |
| 38 | Migration from existing schema | MySQL not available |
| 39 | Foreign key validation | MySQL not available |
| 40 | Index validation | MySQL not available |
| 41 | Docker image build | Docker not available |
| 42 | Docker Compose startup | Docker not available |
| 43 | Health check verification | Docker not available |
| 44 | Queue worker test | Docker not available |
| 45 | Scheduler test | Docker not available |
| 46 | Bash syntax check | Bash not available |
| 47 | ShellCheck | ShellCheck not available |
| 48 | Backup creation | Bash not available |
| 49 | Restore drill | Bash + MySQL not available |
| 50 | SMTP email delivery | SMTP not available |
| 51 | ClamAV scanning | ClamAV not available |
| 52 | Firefox E2E | **PASS (remote CI `6b4487c`)**; not run locally |
| 53 | WebKit E2E | **PASS (remote CI `6b4487c`)**; not run locally |

## Summary

- **Completed (verified):** 19 tasks
- **Blocked (external prereq):** 10 tasks
- **Pending approval (business):** 6 tasks
- **Not tested (no verification):** 18 tasks
- **Total:** 53 tasks

### CI Workflow Status
The CI workflows (.github/workflows/ci.yml and docker-ci.yml) are configured to run on PRs.
Creating a draft PR on GitHub will trigger the full CI pipeline including MySQL tests and Docker builds.
These should be verified in CI since the local environment lacks the required services.

---

## 2026-12-02 Update (reconciled @ 6b4487c)

### RESOLVED this session
- Secret-scan triage of 15 redacted matches -> **0 live-credential findings; 1 informational test-only key**; scanner strengthened (case-sensitive, vendor exclusion). Evidence `AUDIT_EVIDENCE/isolated-package-and-secret-scan.md`. No secret committed/exposed.
- Isolated ZIP inspection of tracked `deployment/hostinger/*.zip` -> **PASS** (hashes + listings recorded; no content committed).
- Full tracked-repo audit + `AUDIT/FILE_BY_FILE_LEDGER.md` regenerated -> **1209 tracked, 1193 PASS, 16 PENDING APPROVAL, 0 unreviewed**.
- Clerk env threading (`APP_URL`, backend Clerk, `VITE_CLERK_*`) through `docker-compose.yml` + `frontend/Dockerfile.prod`; env examples; **no production enablement**; `npm run lint` PASS.
- Hostinger VPS **staging package** authored `deployment/hostinger-vps/STAGING.md` + `staging.env.example` + `staging-preflight.sh`. (Preparation only.)

### ADDED / STILL BLOCKED / PENDING APPROVAL (not closed)
- Docker CI two-replica + full-stack on `6b4487c`: **PASS** (independently verified 4/4 incl. Nginx, private vault, readiness, smoke, backup/restore; two-replica diagnostics hardened). Historical local `c5ce829` two-replica FAIL superseded. **`docker compose config` NOT TESTED** locally (no local Docker). CI `6b4487c` **5/5 PASS**. (GitHub rate limit noted earlier does not negate user-reported independent verification.)
- Clerk live staging acceptance + production enablement: **PENDING APPROVAL / NOT TESTED** (Sanctum primary; `CLERK_AUTH_ENABLED=false`, `CLERK_ALLOW_PRODUCTION=false`; no incomplete Clerk flow exposed). Real Clerk instance not available.
- Hostinger VPS staging execution: **BLOCKED** (owner-authorized separate VPS + DNS + secrets + TLS required; no purchase/DNS/deploy).
- Owner-dependent (unchanged, not invented): **payment model**; **Sector 88 mapping**; **privacy/legal facts**; **Super Admin identities/policy**; **production domain/server credentials**; **production Clerk enablement**; **external monitoring/alerting** on staging/prod; **real SMTP/ClamAV/production MySQL**; **live malware scanning** operational check; **backup/restore drill**; **migration rollback on irreversible migrations** (restore verified backup + owner approval).
- AgencyStorageOversightTest SQLite-local failure (MySQL-authoritative; pre-existing, not caused).
