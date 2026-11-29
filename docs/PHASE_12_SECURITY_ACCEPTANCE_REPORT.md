# Phase 12 — Security Acceptance Report (independent)

Baseline: `origin/main` @ `1a899db`.

## Method

Source inspection of exact files + independent test runs. Previous agents' reports were not trusted without reproduction.

## Findings

| ID | Severity | File / method | Reproduction / evidence | Previous claim | Independent result | Disposition |
|----|----------|---------------|--------------------------|----------------|--------------------|-------------|
| SEC-01 | P1 | `ClamAVScanner::scanViaClamd()` line 152 | `fread()===false → break`; with fail-closed on base config false, an incomplete stream can be treated as clean | "fixed in critical repairs" | **Confirmed absent on base**; fix exists on unmerged `fix/critical-security-integrity-repairs` and phase-9 branch | PROVISIONAL — unmerged |
| SEC-02 | P1 | `SecureFileStore::storeUpload/putBytes/move` | Unchecked `Storage::put()` results; source deleted before destination verified | "fixed" | **Confirmed absent on base**; fix on unmerged branches | PROVISIONAL — unmerged |
| SEC-03 | P1 | `AgencyStaffController` | No `delegatablePermissions()` helper; manager can create custom role with unheld permissions | "closed in Phase 7 Part A" | **Confirmed absent on base**; fix on unmerged branch `8f461da` | PROVISIONAL — unmerged |
| SEC-04 | P1 | `InquiryController::findScopedForAgent()` | No `isCrossAgency` guard; non-platform user without agency context can issue unscoped query | "fixed" | **Confirmed absent on base**; fix on unmerged branch | PROVISIONAL — unmerged |
| SEC-05 | P1 | `CrmLeadsTest` CSV export ×2 + `TransactionFinanceDataIsolationTest` ×1 | Reproduced 3 failures on base | "fixed in Phase 8" | **Confirmed**: base still uses `getContent()`; branch uses `streamedContent()` | PROVISIONAL — unmerged |
| SEC-06 | — | CAPTCHA | `InquiryCaptcha` issue/verification + honeypot present in `InquiryController` | verified | VERIFIED on base | VERIFIED |
| SEC-07 | — | OAuth | `Cache::pull('auth:google:state:...')`, single-use state, nonce, `google_error=invalid_state` | verified | VERIFIED on base (mocked tests only) | VERIFIED (mocked) |
| SEC-08 | — | Secret scan | Only `.env.example` tracked; no hardcoded secrets | verified | VERIFIED | VERIFIED |
| SEC-09 | — | Dependencies | composer audit 0 advisories; npm audit 0 vulnerabilities | verified | VERIFIED | VERIFIED |
| SEC-10 | — | Audit logs | Platform requires `admin.view_audit_logs`; agency-scoped reporters; no write route (append-only at app boundary) | verified | VERIFIED on base | VERIFIED |

## Acceptance decision

No P0/P1 security finding is **resolved in the reviewed baseline**. Five P1 findings are fixed only on unmerged branches. Security acceptance for main is therefore **NOT GRANTED**. Merge/integration of the repair branches is a required owner decision; this reviewer does not merge code.

No real ClamAV daemon, real SMTP, real Google OAuth, or production penetration test was performed — those remain BLOCKED/NOT TESTED and are not treated as verified.
