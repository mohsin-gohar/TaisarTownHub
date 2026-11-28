# Phase 9.6 — Private Vault Persistence Audit

Status: **VERIFIED** (feature/unit level; real storage failure injection limited)

## Scope inspected

- `backend/app/Services/SecureFileStore.php` (full read)
- `backend/app/Services/FileVaultCrypto.php`
- `backend/config/filesystems.php`, `config/vault.php`
- `backend/app/Http/Controllers/Api/DocumentController.php`
- `backend/tests/Feature/FileVaultSecurityTest.php`, `MalwareUploadEnforcementTest.php`
- `backend/app/Console/Commands/PurgeQuarantine.php`, `EncryptVault.php`

## Critical ancestry finding / fixes re-applied

`SecureFileStore` in the Phase 8 base lacked all write-result checks. Re-applied:

| Severity | Defect | Fix |
|----------|--------|-----|
| P1 | `storeUpload()` ignored `Storage::put()` result and failed reads | check read (`filesize` guard) and `put()===false`/`exists()`; throw |
| P1 | `putBytes()` ignored write result | check `put()===false`/`exists()`; throw |
| P1 | `move()` deleted source before destination verification | verify source exists, verify destination write/exists, delete source only after |
| P1 | `scanStored()` ignored `file_put_contents()` result | skip scan on failed temp write, unlink temp |

## Verified invariants

- Private disks `documents`/`quarantine` declared outside web root, `serve => false` (config/filesystems.php) — VERIFIED.
- Encryption AES-256-GCM from `APP_KEY`, legacy plaintext transparently readable, `vault:encrypt` re-writes — VERIFIED (`FileVaultCrypto`, `EncryptVault`).
- Download goes through `SecureFileStore::response()` only after controller auth + tenant + permission + audit — VERIFIED (`DocumentController::findScoped()` agency filter).
- Path escape: relative paths on named disks, safe `Content-Disposition` via `safeDispositionName()` (CR/LF/control/quotes stripped) — VERIFIED.
- Missing file → HTTP 410, no stack trace — VERIFIED (`response()`).
- Quarantine purge keeps metadata if physical delete fails; audit record per purge — VERIFIED.
- Cross-agency file access → 404 via `findScoped()` — VERIFIED (`FileVaultSecurityTest` in full suite).

## Tests

Full suite: `FileVaultSecurityTest`, `MalwareUploadEnforcementTest`, `DocumentVaultTest` pass (503 passed overall; 10 unrelated pre-existing failures documented).

## Not tested

- Real backup/restore of a disposable vault archive with a real MySQL dump — **NOT TESTED** (scripts reviewed; no drill executed in this phase). See `PHASE_9_BACKUP_TARGET_RECOVERY_AUDIT.md`.
- Actual disk-full/permission-denied injection against the configured disks — not executed; failure handling verified by code and unit-level checks.
