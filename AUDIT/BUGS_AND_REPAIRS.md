# Bugs and Repairs

## Fixed Issues

### BUG-001: Backup script syntax error
- **File:** `scripts/backup.sh`
- **Lines:** 26, 41
- **Issue:** Literal `\n` sequences instead of actual newlines caused `bash -n` to fail with "syntax error: unexpected end of file"
- **Fix:** Replaced literal `\n` with actual line breaks
- **Status:** FIXED

### BUG-002: Chromium E2E ambiguous nav selector
- **File:** `frontend/e2e/public-pages.spec.ts`
- **Line:** 15
- **Issue:** `page.locator('nav')` matched multiple navigation elements, causing Chromium failure
- **Fix:** Changed to `page.getByRole('navigation')` which targets the intended element
- **Status:** FIXED

### BUG-003: Docker CI missing test APP_KEY at workflow level
- **File:** `.github/workflows/docker-ci.yml`
- **Issue:** Compose interpolates docker-compose.yml before merging CI override, causing `${APP_KEY:?...}` to fail
- **Fix:** Added `APP_KEY` to workflow-level env
- **Status:** FIXED

### BUG-004: API prefix mismatch on Hostinger
- **File:** `backend/bootstrap/app.php`
- **Issue:** Laravel registered routes at `/api/api/*` instead of `/api/*` on Hostinger where the front controller is at `/api/index.php`
- **Fix:** Added `apiPrefix: ''` to `withRouting()`
- **Status:** FIXED

### BUG-005: Stray `use RuntimeException;` in migrations
- **File:** `backend/database/migrations/2026_11_28_000002_complete_legacy_foreign_keys_and_indexes.php`
- **File:** `backend/database/migrations/2026_11_28_000004_add_database_numeric_check_constraints.php`
- **Issue:** PHP 8.3 treats `use RuntimeException;` as "non-compound name has no effect" error
- **Fix:** Removed the stray use statements
- **Status:** FIXED

### BUG-006: Clerk authentication was reverted on main
- **Files:** Multiple (see CLERK_AUTH_AUDIT.md)
- **Issue:** Clerk Stage 3 was reverted, leaving only Sanctum. The feat/clerk-auth-integration branch had the implementation.
- **Fix:** Restored and hardened Clerk from the branch, made additive to Sanctum
- **Status:** FIXED

### BUG-007: Frontend API token provider missing
- **File:** `frontend/src/services/api.ts`
- **Issue:** No mechanism to resolve Clerk tokens at request time; Clerk bridge had no way to inject tokens
- **Fix:** Added `setApiTokenProvider`, `getSanctumToken` functions and updated `apiFetch` to use provider
- **Status:** FIXED

---

## Open Issues

### ISSUE-001: Phase 3 static text says "84, 85, 88"
- **File:** `frontend/src/App.tsx` line 617
- **Issue:** Static text lists Sector 88 as Phase 3, but Sector 88 is deliberately unassigned
- **Status:** DOCUMENTED — needs content fix
- **Priority:** P2

### ISSUE-002: Malware scanning disabled in CI
- **File:** `docker-compose.ci.yml`
- **Issue:** `MALWARE_SCAN_ENABLED: "false"` in CI for speed
- **Status:** INTENTIONAL — CI doesn't have ClamAV
- **Priority:** P2

### ISSUE-003: Email delivery uses log driver on shared hosting
- **Issue:** No SMTP available on Hostinger shared hosting
- **Status:** BLOCKED — requires VPS or SMTP service
- **Priority:** P0

### ISSUE-004: ClamAV not available on Hostinger shared hosting
- **Issue:** Shared hosting lacks ClamAV; fail-closed set to false
- **Status:** BLOCKED — requires VPS with ClamAV
- **Priority:** P0
