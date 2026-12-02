# Isolated Package Inspection and Secret Scan

Generated: 2026-12-02T06:22:30Z
HEAD: `c5ce829aada25ef7d4a44d21672cfd9258be0cf9`

Every archive was extracted into a fresh temporary directory outside the repository. No archive content is committed and every credential-like match is reported only as a redacted fingerprint.

## Archive `deployment/hostinger/backend-app-93ada3d.zip`

Size: 16289466 bytes
SHA-256: `cc1f53b1d4380fe685c98460a2c667eed1e499d6b9779b6da6a5d4610a792279`
Files extracted: 7570

Top-level entries:
- `app`
- `bootstrap`
- `config`
- `database`
- `public`
- `resources`
- `routes`
- `storage`
- `vendor`
- `artisan`
- `composer.json`
- `composer.lock`

Largest files:
- `vendor/composer/autoload_static.php` (800735 bytes)
- `vendor/composer/autoload_classmap.php` (729324 bytes)
- `vendor/laravel/framework/src/Illuminate/Foundation/resources/exceptions/renderer/dist/scripts.js` (713443 bytes)
- `storage/app/public/maps/taiser-town-map-page-03.jpg` (671249 bytes)
- `storage/app/public/maps/taiser-town-map-page-08.jpg` (666762 bytes)
- `storage/app/public/maps/taiser-town-map-page-04.jpg` (643462 bytes)
- `storage/app/public/maps/taiser-town-map-page-09.jpg` (641595 bytes)
- `storage/app/public/maps/taiser-town-map-page-11.jpg` (619134 bytes)
- `storage/app/public/maps/taiser-town-map-page-06.jpg` (607956 bytes)
- `storage/app/public/maps/taiser-town-map-page-05.jpg` (606021 bytes)
- `storage/app/public/maps/taiser-town-map-page-07.jpg` (595920 bytes)
- `storage/app/public/maps/taiser-town-map-page-10.jpg` (548088 bytes)
- `storage/app/public/maps/taiser-town-map-page-02.jpg` (540321 bytes)
- `storage/app/public/maps/taiser-town-map-page-01.jpg` (475559 bytes)
- `vendor/nesbot/carbon/src/Carbon/CarbonInterface.php` (446647 bytes)

Status: PASS (archive readable, extracted in isolation)

## Archive `deployment/hostinger/backend-public-93ada3d.zip`

Size: 1312 bytes
SHA-256: `490076ff08d7b981b226fc88741c9bb6964b041c2626bbc295f98a6fca0033c4`
Files extracted: 4

Top-level entries:
- `.htaccess`
- `favicon.ico`
- `index.php`
- `robots.txt`

Largest files:
- `index.php` (873 bytes)
- `.htaccess` (740 bytes)
- `robots.txt` (24 bytes)
- `favicon.ico` (0 bytes)

Status: PASS (archive readable, extracted in isolation)

## Secret scan (values redacted)

Scope: every tracked file (``git ls-files``), both extracted archives, and ``frontend/dist`` build artifacts.

The scan is case-sensitive. Third-party vendor documentation/code samples are scanned for live credentials but their `BEGIN PRIVATE KEY` example markers are treated as documentation rather than findings.

- [INFORMATIONAL] `Private key block` in `backend/tests/Feature/ClerkAuthTest.php` line 34 (sha256:3021D90EB943)

Result: PASS - no live-credential pattern matched in tracked files, archives, or build artifacts (1 informational item(s) triaged below).

### Triage

- `Private key block` (1 match(es)): test-only fixture or documentation/code sample markers, not live credentials. The only tracked source match is the static TEST-ONLY RSA key in `backend/tests/Feature/ClerkAuthTest.php`; it is not used by production code.
- AWS/Lighthouse: the audit evidence JSON contains a base64 screenshot payload whose random text matched the AWS pattern only under case-insensitive matching; the case-sensitive scan (AWS IDs are uppercase) finds no match. False positive.
- Stripe vendor README: contains a documented `sk_test_...` placeholder, not a live key; live-key patterns (`sk_live_`, `rk_live_`) did not match.

## Archive summary

- deployment/hostinger/backend-app-93ada3d.zip PASS (SHA-256 cc1f53b1d4380fe685c98460a2c667eed1e499d6b9779b6da6a5d4610a792279, 7570 files)
- deployment/hostinger/backend-public-93ada3d.zip PASS (SHA-256 490076ff08d7b981b226fc88741c9bb6964b041c2626bbc295f98a6fca0033c4, 4 files)

Cleanup: temporary extraction directories removed after scanning.

