# TLS Transactional Fix & VPS Deployment Readiness — Historical Report

**Branch:** `feat/agency-ui-repair-deploy`
**Starting commit:** `c9b2c0048afff8702c6ccc05857cf73566d29170`
**Final commit:** see `git log -1` after delivery commit.

## Verdicts

- **REPOSITORY-SIDE DEPLOYMENT READY** — TLS lifecycle is transactional, tested with 128
  passing failure-injection checks (131 total; 3 POSIX-mode skips on Windows); all repository checks pass.
- **VPS RUNTIME VERIFIED** — NO (no VPS/Docker/ClamAV/live DNS access in this environment).
- **PRODUCTION DEPLOYMENT READY** — NO (owner must complete VPS runtime validation).

## Defects fixed

1. **Non-atomic cert/key replacement** — replaced two independent `mv` operations with
   versioned releases and ONE atomic `current` symlink switch using a same-filesystem rename.
2. **Missing explicit error handling** — every `mkdir`, `cp`, `chmod`, `mv`, `ln`, `docker
   compose stop/start`, `nginx -t` and reload is checked; no `|| true` on correctness paths.
   Validation helpers now `return 1` on failure (they previously only printed a message and
   execution continued — a real bug uncovered by failure injection).
3. **Success-path rollback bug** — EXIT trap used to roll back even on exit 0; now success
   exits without touching the active release.
4. **`ok()` undefined in `tls-renew.sh`** — removed; `tls_ok` used consistently.
5. **Hard-coded `LE_DIR`** — now `TLS_LE_DIR` override for isolated tests; production default
   unchanged.
6. **Unused `--email` option in renewal** — removed from usage and parser.
7. **Nginx/mount path mismatch** — `nginx.conf`, `preflight.sh`, `deploy.sh`, `smoke-test.sh`
   now use `/etc/nginx/ssl/current/...`; the existing `./nginx/ssl:/etc/nginx/ssl:ro` bind
   mount resolves the relative symlink correctly.
8. **Docs** — INSTALL/README/readiness/blocker reports describe the release layout, recovery,
   rollback, logs and the single systemd renewal mechanism.

## Certificate layout

```
nginx/ssl/releases/<release-id>/fullchain.pem   (644)
nginx/ssl/releases/<release-id>/privkey.pem     (600)
nginx/ssl/current -> releases/<release-id>      (ONE atomic switch)
```
Previous releases are preserved; rollback points `current` at the last good release.
No private key material is committed.

## Tests actually run

| Check | Result |
|---|---|
| `bash -n` on all deployment scripts | PASS (0 failures) |
| TLS failure-injection suite (mocked docker/certbot, real openssl) | PASS — 128 pass, 0 fail, 3 skip (131 checks) |
| `npm run verify` (lint + 160 tests + build + prerender + bundle check) | PASS |
| `php artisan test` | see test output evidence in final message |
| `git diff --check` | PASS (exit 0) |
| Secret scan (keys/passwords/tokens in changed docs/scripts) | PASS — 0 hits |
| ShellCheck | NOT RUN — not installed locally |
| `docker compose config` | BLOCKED — Docker not installed locally |

Failure-injection coverage: success install, first install, cert copy failure, key copy
failure, chmod failure, validation failure, invalid cert/key, mismatch, missing SAN, expired,
near-expiry, symlink failure, atomic switch failure, certbot failure, dry-run, nginx stop/start/
config-test/reload failures, failed recovery, EXIT/INT/TERM, preservation of the previous
release, and nginx originally running vs stopped. No migration/deploy is executed by either
TLS script.

## Remaining VPS-only actions

1. Provision Hostinger VPS; install Docker from official repo; configure firewall/SSH.
2. Confirm DNS A records; bootstrap certificates with `tls-bootstrap.sh --confirm-dns`.
3. Install the systemd timer; disable certbot.timer; verify `journalctl -u ...`.
4. Run `preflight.sh`, `deploy.sh --pin <sha>`, strict `smoke-test.sh`.
5. Exercise ClamAV clean/EICAR/fail-closed and backup/restore drill on the VPS.
6. Swap the production domain only after staging verification (owner-controlled).
