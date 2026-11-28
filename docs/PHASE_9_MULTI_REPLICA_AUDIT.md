# Phase 9.7 — Multi-Replica & Concurrency Safety Audit

Status: **BLOCKED** (no Docker / shared infrastructure available)

## Scope inspected

- `backend/docker-compose.yml` / `Dockerfile` (if present), `.env.example`, `config/session.php`, `config/cache.php`, `config/queue.php`, `config/filesystems.php`, `config/vault.php`.
- Scheduler overlap registration (`routes/console.php`), database locks in critical services (`AgencyPromotionService`, `FinanceController`) — note: the latter's concurrency repairs are on an **unmerged** branch and are NOT in this ancestry.
- Private storage: local disks `documents`/`quarantine` under `storage/app/private`.
- Encryption key: `APP_KEY` from env (consistent across replicas if shared).

## Findings

| Severity | Finding | Evidence | Disposition |
|----------|---------|----------|-------------|
| — | Session driver default `database` in this deployment (`.env SESSION_DRIVER=database`) → shareable across replicas | `.env` | VERIFIED by config |
| — | Cache/queue drivers `database` → shared DB, no instance-local state for those | `.env` | VERIFIED by config |
| — | Scheduler jobs use `withoutOverlapping()` (cache/database-backed lock) | console.php | VERIFIED by config |
| — | Private vault is local disk (`storage/app/private`) — **not** shared across replicas | config/filesystems.php | BLOCKING DESIGN GAP for multi-replica |
| — | Temporary scans use `sys_get_temp_dir()` — instance-local, but ephemeral and deleted in `finally` | SecureFileStore | VERIFIED (not persistent business data) |
| P1 | Private document bytes are on instance-local disk; two backend replicas would see different vaults unless shared storage is configured | config/filesystems.php | DOCUMENTED — owner must provision shared storage |
| — | No Docker daemon in this environment | `Get-Command docker` empty | BLOCKED |

## Tests

No two-instance tests were run. No Docker Compose smoke test. **No claim of multi-replica verification.**

## Requirement for verification (owner action)

Provision Docker + shared storage + Redis (or database-backed shared locks) and run:
1. Two backend instances against the same DB.
2. Upload a document via instance A, download via instance B.
3. Run scheduler on both instances concurrently; assert no duplicate alerts/purges.
4. Restart one instance mid-job; assert ledger and vault consistency.
