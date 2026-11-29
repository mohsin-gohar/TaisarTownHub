# Hostinger Premium Compatibility Report (honest assessment)

> **Update (VPS authoritative path):** Full-stack production SaaS target is Docker Compose on Hostinger VPS (`deployment/hostinger-vps/`). This report remains valid for Hostinger Premium shared hosting limitations (no ClamAV daemon, limited workers/Redis/private-vault guarantees). Do not disable `MALWARE_SCAN_ENABLED` or `MALWARE_SCAN_FAIL_CLOSED`.

**Verified locally:** 2026-11-30 · **No Hostinger account access was used.**

## Confirmed from source / local checks

| Item | Evidence | Status |
|---|---|---|
| Laravel version | `composer.lock` → laravel/framework `v12.73.0`, sanctum `4.3.3` | ✅ |
| PHP requirement | `composer.json` `php ^8.2`; local PHP 8.2.12 | ✅ 8.2+ needed |
| Composer validate | `composer validate --no-check-publish` → "valid" | ✅ |
| Production dependencies | `composer install --no-dev --prefer-dist --optimize-autoloader` completed (75 installs, package:discover OK) — vendor in `backend-app.zip` | ✅ |
| PHP extensions locally | pdo_mysql, bcmath, gd, zip, curl, mbstring, openssl, dom, xml, fileinfo, ctype, json, tokenizer, opcache present | ✅ |
| Composer platform reqs | all non-dev platform requirements success locally | ✅ |
| Frontend build | `npm ci` + Vite build + prerender (29 pages) | ✅ |
| Bundle safety | no localhost API URL, no backend secret strings, `check:bundle` OK | ✅ |

## Hostinger Premium shared hosting — capability audit

| Capability | Premium shared support | Consequence / action |
|---|---|---|
| PHP 8.2/8.3 selection | Available in hPanel (verify on your plan) | Select 8.2/8.3 |
| Required PHP extensions | Usually available; MUST verify with phpinfo | If `intl`/`gd`/`bcmath` missing, app features fail — check before go-live |
| Composer on server | SSH may be available, but **not required** | `vendor/` is included prebuilt; no server-side composer needed |
| SSH / SFTP | Premium typically includes SFTP; verify in hPanel account details | Needed for precise file placement |
| MySQL 8 | Provided via hPanel | Create DB + dedicated user; get host/name/user/pass from hPanel |
| API subdomain document root | Hostinger shared subdomains normally use `public_html/<subdomain>`; arbitrary doc root outside `public_html` is **not guaranteed** | Use `public_html/api` + patched `index.php` pointing to the private app. If hPanel offers a custom doc root, use `<private>/public` and the original `index.php` instead. Verify in hPanel. |
| PHP execution/timeout/upload limits | Plan-dependent | Verify `upload_max_filesize`/`post_max_size` ≥ 50M, `max_execution_time` ≥ 300 via phpinfo; map/document uploads need this |
| Private storage outside web root | Yes — app lives in `<home>/taisartownhub-backend` | Private vault/document files stay non-public |
| Symbolic links | Plan-dependent | `storage:link` may be blocked → public media URLs break; test in staging |
| Queue workers | **No persistent background processes** | `QUEUE_CONNECTION=database` + cron `queue:work --stop-when-empty`. Latency/limits apply; not equivalent to supervised workers |
| Cron scheduler | hPanel Cron Jobs available | `schedule:run` every minute works |
| Redis | Not available on typical Premium shared | Use `CACHE_STORE=database`, `SESSION_DRIVER=database`; leave `REDIS_*` blank |
| ClamAV daemon | **Not available** | ⚠️ **Production blocker** — see below |

## ClamAV blocker — must be read

The backend requires `MALWARE_SCAN_ENABLED=true` **and** `MALWARE_SCAN_FAIL_CLOSED=true`
in production (`backend/config/malware.php`, `app/Providers/AppServiceProvider.php`,
`app/Console/Commands/ProductionCheck.php`). With fail-closed enabled, **every upload is
rejected unless a real ClamAV verdict is produced**. Hostinger Premium shared hosting
cannot run a ClamAV daemon and cannot install system packages.

- **Do not** set `MALWARE_SCAN_ENABLED=false` or `MALWARE_SCAN_FAIL_CLOSED=false` to
  make uploads "work" — that weakens security and is explicitly out of scope.
- Consequence: document uploads, media studio uploads and map image uploads will fail
  on Premium shared until a real scanner is available.
- Minimum suitable alternative: a VPS (or Hostinger VPS plan) where ClamAV, Redis,
  supervised queue workers and the scheduler can run as in `docker-compose.yml`.
  No hosting upgrade was purchased or recommended as a purchase here.

## Verdict

- **React static frontend on Premium shared: SAFE** (after staging verification).
- **Laravel API on Premium shared: FUNCTIONAL WITH LIMITATIONS** — auth, CORS, Sanctum,
  private vault and tenant isolation are preserved; queued mail/alerts and scheduled
  jobs are best-effort via cron.
- **File-upload features: BLOCKED** by the ClamAV fail-closed requirement.
- **Full production go-live: NO-GO until the ClamAV blocker is resolved** or the owner
  explicitly accepts a documented, reviewed alternative. No security control was changed.
