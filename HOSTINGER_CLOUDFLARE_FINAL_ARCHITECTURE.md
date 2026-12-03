# TaisarTownHub — Final Hostinger + Cloudflare R2 Architecture

**Date:** 2026-12-03  
**Status:** Repository implementation + design finalised. **Production deployment: NOT performed / NOT authorised.**  
**Non-negotiable architecture:** Hostinger keeps website + Laravel + MySQL. Cloudflare R2 keeps private files. A separate private ClamAV service performs scanning only.

## Status labels used in this document

- **Implemented locally** — code/config exists in this repository.
- **Tested locally** — exercised with fake storage / fake scanner / isolated local DB; not production.
- **Verified against real R2** — only with real Cloudflare credentials and a passing `r2:smoke`. **Not done.**
- **Verified against actual scanner** — only with a real ClamAV verdict from the chosen service. **Not done.**
- **Verified on live Hostinger** — confirmed on production with captured evidence. Only `/api/health` config signals exist today.
- **Requires credentials** / **Requires manual setup** / **Requires purchase or separate infrastructure** / **Blocked** — as written.

## 1. The final architecture (fixed)

| Layer | Location | Responsibility | Status |
|---|---|---|---|
| React frontend | Hostinger shared hosting | Public SPA, authenticated dashboards | Implemented locally; deployment not verified |
| Laravel backend | Hostinger shared hosting (`.../taisartownhub-backend`) | Auth, MFA, RBAC, tenancy, API, file metadata, quarantine, downloads | Implemented locally; live `/api/health` reachable |
| Primary database | **Hostinger MySQL (existing)** — single source of truth | users, agencies, bookings, orders, permissions, subscriptions, audit logs, file metadata, quota usage/reservations, jobs | Implemented locally; live `Mysql connected` |
| File bytes | **Cloudflare R2, one private bucket** | agency documents, property images, videos, PDFs, gallery images, other large uploads | Implemented locally (private disk + gateway); **Requires credentials + manual setup** |
| Malware scanning | **Separate private ClamAV HTTPS service** (scanning only) | genuine clean/infected verdicts; no website, no database | Implemented locally (adapter + reference service); **Requires separate infrastructure + manual setup** |

**Explicitly excluded / forbidden:** Cloudflare D1, Hyperdrive, moving users/agencies/bookings to Cloudflare, a second application database, migrating the main website to a VPS, rewriting models/repositories for D1, public R2 URLs, local ClamAV daemon on Hostinger shared hosting, disabling malware scanning or fail-closed, changing `APP_KEY`, deleting source data before migration, destructive DB commands, purchases/payments.

## 2. Request / data flow (as implemented)

### Upload (documents, versions, media)
1. Laravel authenticates user (`AuthorizesApi`, `EnsureMfaVerified`) and resolves agency (`AgencyContext`).
2. `requireAgency` + permission check + tenant-scoped property/folder validation.
3. `UploadSecurity::evaluate` — extension allowlist, MIME sniffing, magic bytes.
4. **Real malware scan before storage.** `MalwareScanner::scan($file->getRealPath())` on the original plaintext temp file. With `MALWARE_SCANNER=remote`, `RemoteClamAVScanner` posts bytes over authenticated HTTPS to the private scanner, verifies the signed verdict, checksum and nonce.
5. Fail-closed (`MALWARE_SCAN_FAIL_CLOSED=true`): unavailable/infected/error → isolated `quarantine` bytes (`DocumentQuarantine`), **422**, no approved metadata. Never `scanned_clean`.
6. `AgencyStorageQuotaService::reserve()` — `DB::transaction` + `Agency::lockForUpdate` + unique tenant token, `used + reserved + requested <= 2,147,483,648`.
7. `SecureFileStore::storeUpload('documents', ...)` — AES-256-GCM (`FILE_VAULT_ENCRYPTION`, key from unchanged `APP_KEY`) then private write. `resolveDisk` maps logical `documents` → `documents` (default) or `r2` (opt-in after real smoke).
8. Short DB transaction: metadata + `commitReservation()`. Commit re-validates capacity (hardened this phase) so an expired/released reservation cannot over-commit.
9. Authorized download only: Laravel streams decrypted bytes via `SecureFileStore::response()` after tenant + permission + `scan_status=scanned_clean` checks. No permanent public URL.

### Quarantine / rescan
`Document::rescan` → `SecureFileStore::scanStored` (decrypt to private OS temp → remote scan → unlink) → clean promotes, infected/unavailable stays held; `vault:purge-quarantine` erases expired quarantine bytes byte-first.

### Deletion / quota
Soft trash retains bytes and usage; `forceDestroy`/`Media::destroy` delete the correct object (via `SecureFileStore`) **before** row deletion; failed deletes keep metadata for reconciliation. Failed uploads delete written bytes and release reservations.

## 3. Database boundary — preserved

- Hostinger MySQL remains the only application database. No D1/Hyperdrive/no second DB.
- All existing migrations, foreign keys, transactions, tenant relationships and `agency_storage_*` additive tables remain unchanged in structure.
- If R2 is unavailable: database reads/writes for non-file operations continue normally; only file bytes are affected. Downloads return 503/410 (hardened `SecureFileStore::response`) rather than contaminating metadata; quota is not silently changed.
- `APP_KEY` never changed; vault key material derived from it is preserved.

## 4. What changed in this phase (repository only)

- **New** `backend/app/Services/RemoteClamAVScanner.php` — opt-in `MALWARE_SCANNER=remote` adapter with HTTPS-only transport, Bearer token, HMAC request/response signatures, checksum+nonce binding, bounded retries, strict size limit, sanitized logs, fail-closed-compatible results.
- **New** `scanner-service/` — reference scanning-only service (`app.py`, env/nginx/systemd examples). Not a website host, not a database.
- `backend/config/malware.php` — `remote` config block; `scanner` comment documents `clamav|remote`. Defaults unchanged.
- `backend/app/Providers/AppServiceProvider.php` — driver selection; `clamav` remains default, unknown values fall back to it; master switch still wins.
- `backend/app/Http/Controllers/Api/HealthController.php` — additive `malware_scanning.driver` field for operator visibility.
- `backend/.env.example`, `backend/.env.production.example` — R2 and remote-scanner placeholders only; **no secrets**.
- `backend/app/Services/SecureFileStore.php` — allowlisted disk mapping (typo cannot route to an unintended disk) and outage-safe download responses (503 vs 410).
- `backend/app/Services/AgencyStorageQuotaService.php` — commit-time re-validation; expired/released/over-capacity reservations now fail the upload instead of creating false metadata.
- **New tests** `RemoteClamAVScannerTest` (15 tests) + disk-fallback test. Unit suite: **43 passed / 382 assertions**.

## 5. Remaining external blockers (unchanged in reality)

| Blocker | Status |
|---|---|
| Real R2 bucket + bucket-scoped credentials + `r2:smoke` pass | Requires credentials; Requires manual setup; Requires external service |
| Real private scanner server with ClamAV, TLS, firewall, secrets | Requires purchase or separate infrastructure; Requires manual setup |
| SMTP activation + real email delivery | Requires credentials; Requires manual setup |
| Hostinger cron/queue execution evidence | Requires manual setup |
| Hostinger MySQL engine/version confirmation + isolated compatibility test | Requires manual setup; Blocked locally |
| Production backup/restore + restore drill | Requires manual setup; Requires external service |
| Explicit deployment authorisation | Blocked |

## 6. Prioritized owner actions

See the final section of `PRODUCTION_EXTERNAL_BLOCKERS_REPORT.md` and `REMOTE_CLAMAV_SCANNER_DEPLOYMENT_GUIDE.md`. In short: (1) provision private scanner, (2) confirm Hostinger MySQL version + backups, (3) activate SMTP, (4) verify cron/queue, (5) create private R2 bucket + token and run `r2:smoke`, (6) only then authorise rollout.

**No production deployment or purchase was performed. Production readiness remains BLOCKED.**
