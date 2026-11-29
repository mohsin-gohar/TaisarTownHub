# Phase 9.5 — ClamAV Health & Malware Scanning Audit

Status: **VERIFIED** (mocked/real-socket fake daemon; real ClamAV daemon BLOCKED)

## Scope inspected (actual latest source — previous reports not trusted)

- `backend/app/Services/ClamAVScanner.php` — full read (251 lines)
- `backend/config/malware.php`
- `backend/app/Services/SecureFileStore.php::scanStored()`
- `backend/app/Http/Controllers/Api/DocumentController.php` — scan/quarantine integration
- `backend/tests/Feature/MalwareScanningTest.php`, `MalwareUploadEnforcementTest.php`
- `backend/tests/Support/fake_clamd.php`

## Critical ancestry finding

The Phase 8 base did **not** contain the earlier OpenCode fail-closed repairs: `fread()===false → break` was still present in both the file-stream and reply-read loops, and a truncated reply without NUL terminator was accepted as clean. These were **re-applied in this branch** with a new regression test.

## Fixes applied

| Severity | Defect | Fix | Test |
|----------|--------|-----|------|
| P1 | `fread()===false` during file stream → `break` (incomplete data could be reported clean) | `return null` and close handle | `MalwareScanningTest` (existing incomplete-read coverage + new truncated-reply test) |
| P1 | `fread()===false` during reply read → `break` (partial reply processed) | `return null` | same |
| P1 | Reply lacking NUL terminator (e.g. daemon dies mid-reply after writing `OK`) accepted as clean | require `str_contains($response, "\0")` before any verdict; else `return null` | **new** `test_reply_without_nul_terminator_is_never_reported_as_clean` |

## Verified invariants (fake clamd daemon — real INSTREAM framing)

- clean `OK\0` → clean; infected `... FOUND\0` → infected; garbage/empty reply → unknown, never clean; unreachable → skipped or infected (fail-closed) — all PASS.
- Scanner disabled → never reports clean — PASS.
- FILE CONTENT streamed, never server path — PASS (`test_clamd_scan_sends_the_file_content_in_instream_chunks_not_the_path`).
- `scanStored()` temp-file write failure → skipped (Phase 9 re-applied fix).
- Production check flags `malware.enabled=false` / `fail_closed=false` as FAIL in production — VERIFIED in `ProductionCheck`.

## Non-negotiable

No clean/success fallback was introduced. Fail-closed behavior preserved and strengthened.

## Real daemon verification

**BLOCKED** — no `clamd`/`clamscan` binary in environment. All positive scan results come from a fake clamd process over a real TCP socket, not a real virus database. Real-signature detection and daemon health checks remain BLOCKED.
