# Remote Private ClamAV Scanner — Implementation Report

**Date:** 2026-12-03  
**Scope:** Repository implementation + fake-scanner tests. **No production deployment. No server purchased. No secrets exposed.** The Hostinger website and MySQL are unchanged; R2 remains private.

## Status labels

- **Implemented locally** / **Tested locally** / **Verified against actual scanner** (not done) / **Verified on live Hostinger** (not done) / **Requires credentials** / **Requires manual setup** / **Requires purchase or separate infrastructure** / **Blocked**.

## 1. Why a separate scanning service

Hostinger shared hosting cannot be assumed to run a local ClamAV daemon. The final architecture requires a **separate private service that only scans files**. The Laravel app stays on Hostinger; MySQL stays on Hostinger; R2 keeps private file bytes. The scan service never hosts the website or database.

## 2. Existing pipeline verified before change (no order rearrangement)

Actual order in `DocumentController::store` / `storeVersion`, `MediaController::store`:

1. auth/MFA/agency/permission/tenant scope
2. `UploadSecurity::evaluate` (extension, MIME, magic bytes)
3. **`MalwareScanner::scan($file->getRealPath())`** on the original plaintext temp file
4. verdict classification: `skipped` or `'scan_unavailable'` → fail-closed quarantine + 422; `!isClean` → infected quarantine + 422; `isClean` → proceed
5. `AgencyStorageQuotaService::reserve`
6. `SecureFileStore::storeUpload` → `FileVaultCrypto::encrypt` (AES-256-GCM) → private disk write
7. DB transaction: metadata + `commitReservation`
8. failure → delete bytes + release reservation

`Document::rescan` uses `SecureFileStore::scanStored` (decrypt to OS temp, scan, unlink). Nothing in this order was changed. `MALWARE_SCAN_ENABLED=true`, `MALWARE_SCAN_FAIL_CLOSED=true`, `FILE_VAULT_ENCRYPTION=true` remain the production requirements.

## 3. Laravel adapter — `backend/app/Services/RemoteClamAVScanner.php`

**Implemented locally; Tested locally (Http::fake).** Implements the existing `MalwareScanner` contract, so controllers/quarantine/rescan need no changes.

### Transport and authentication
- HTTPS only; plain HTTP endpoint is rejected (`isAvailable() === false`, scan returns a failure).
- `Authorization: Bearer <MALWARE_REMOTE_TOKEN>`.
- Request body = exact file bytes (never a server path), `Content-Type: application/octet-stream`.
- HMAC-SHA256 over canonical string: `POST\n<path[?query]>\nsha256=<hash>\nsize=<n>\ntimestamp=<unix>\nnonce=<random>`; sent as `X-TTH-Scan-Signature: sha256=<hex>` plus `X-TTH-Scan-SHA256`, `-Size`, `-Timestamp`, `-Nonce`.
- TLS verification on by default (`MALWARE_REMOTE_VERIFY_TLS=true`); never disabled by default.

### Verdict contract (distinct states)
| Service `status` | Adapter result | Clean? |
|---|---|---|
| `clean` | `MalwareScanResult::clean('clamav-remote')` | only after signature + checksum + nonce all verify |
| `infected` | `infected('clamav-remote', threats)` | no |
| `error`, `timeout`, `unavailable` | scan failure (fail-closed → `infected(['scan_unavailable'])`; otherwise `skipped` with reason) | no |
| HTTP 401/403 | auth failure, not retried | no |
| HTTP 429/5xx | retryable outage | no |
| Connection exception / timeout | retryable outage | no |
| Unsigned / bad signature / malformed JSON / unknown status / checksum mismatch / nonce mismatch | scan failure | no |

A successful HTTP 200 alone is **never** clean. The detached `X-TTH-Response-Signature` HMAC covers the exact raw response body, so tampering with any verdict field invalidates it. The response must echo the exact uploaded SHA-256 and the request nonce.

### Limits and resilience
- `MALWARE_REMOTE_MAX_BYTES` (default 26,214,400) checked before any request; oversized uploads never leave the app.
- `MALWARE_REMOTE_TIMEOUT` (default 30s), `MALWARE_REMOTE_RETRY` (default 1) with `MALWARE_REMOTE_RETRY_DELAY_MS` (default 200).
- Retry only for transport errors and HTTP 429/5xx. Auth failures, bad signatures, malformed responses and bad checksums are terminal failures.
- Logs contain only scanner name, status class and exception class — never content, token, signature, URL query or file path.

## 4. Driver wiring (default unchanged)

- `backend/config/malware.php`: `scanner = env('MALWARE_SCANNER','clamav')` now documented as `clamav|remote`; new `remote` config block.
- `backend/app/Providers/AppServiceProvider.php`: master switch (`malware.enabled=false`) still returns `DisabledMalwareScanner` first. `remote` resolves `RemoteClamAVScanner`; `clamav` and unknown values resolve the original `ClamAVScanner`. **No silent driver change.**
- `HealthController` adds `malware_scanning.driver` for operator verification.
- `ProductionCheck` untouched: production still FAILs if `enabled`/`fail_closed` are not true.
- `ClamAVScanner` and `DisabledMalwareScanner` preserved verbatim for local/VPS environments.

## 5. Reference scanning-only service (`scanner-service/`)

**Implemented locally; NOT deployed.** Files:
- `app.py` — stdlib HTTPS-behind-proxy service: token check, timestamp window, HMAC request verification, size + checksum validation, private `0600` temp copy, genuine `clamscan --stdout --no-summary` verdict, bounded duplicate cache keyed by `(nonce, sha256)`, detached signed JSON response, byte-first temp deletion, content-free logs.
- `env.example` — placeholders only.
- `nginx.example.conf` — TLS termination, `client_max_body_size 25m`, IP allowlist placeholder.
- `systemd.example.service` — local bind, hardened unit, private temp path.

It does **not** serve the website, does not contain MySQL, and never returns clean on scan error/timeout. **Note:** no Python interpreter is available in this sandbox, so `app.py` was reviewed but **not executed or syntax-checked here**; it must be tested on the target server (`python3 -m py_compile`, EICAR + clean smoke) before use.

## 6. Tests executed (fake scanner)

`php artisan test --testsuite=Unit --filter=RemoteClamAVScannerTest` → **15 passed / 40 assertions**. Full Unit suite → **43 passed / 382 assertions**.

| Required case | Test | Result |
|---|---|---|
| Clean verdict | signed clean response | pass |
| Infected verdict | signed infected + threats | pass |
| Scanner unavailable | missing config, fail-open + fail-closed | pass |
| Timeout | `ConnectionException`, retried | pass |
| Invalid authentication | HTTP 401, not retried | pass |
| Invalid response | bad HMAC key | pass |
| Checksum mismatch | wrong `sha256` reply | pass |
| Malformed response | signed non-JSON | pass |
| Oversized upload | no HTTP request sent | pass |
| Scanner retry | 503 then clean, exactly 2 attempts | pass |
| Duplicate scan request | stale nonce rejected, unique nonces | pass |
| Provider binding | default `clamav`, opt-in `remote`, master switch wins | pass |
| HTTPS requirement | plain HTTP rejected | pass |
| Unsigned response | rejected | pass |

**These are fake-service tests. No real ClamAV verdict and no real remote server were used.**

## 7. Manual verification still required

1. Provision separate private server; install ClamAV + freshclam; deploy `scanner-service/app.py` behind TLS. **Requires purchase or separate infrastructure; Requires manual setup.**
2. Generate two distinct secrets on the server; set `TTH_SCAN_TOKEN` / `TTH_SCAN_SIGNING_KEY`; mirror them server-side on Hostinger as `MALWARE_REMOTE_TOKEN` / `MALWARE_REMOTE_SIGNING_KEY`. **Requires credentials.**
3. Set `MALWARE_SCANNER=remote`, `MALWARE_REMOTE_URL=https://...`, timeout/retry/size/TLS settings; `config:clear && config:cache`.
4. Confirm `/api/health` shows `malware_scanning.driver=remote`, `status=enabled`, `fail_closed=true`.
5. Upload harmless file → verified clean; upload EICAR → rejected/quarantined; stop scanner → fail-closed 422; tamper response/signature → rejected; oversize → rejected. **Verified against actual scanner** only after this.

## 8. Status summary

| Item | Status |
|---|---|
| Adapter + contract + driver wiring + reference service | Implemented locally |
| Fake-scanner tests (11 required cases + extras) | Tested locally |
| Real remote ClamAV service | Requires purchase or separate infrastructure |
| Real clean/infected/outage verdicts | Requires manual setup; Blocked |
| Active driver changed in production | Not done (default remains `clamav`) |
| Production readiness | Blocked until real scanner evidence exists |
