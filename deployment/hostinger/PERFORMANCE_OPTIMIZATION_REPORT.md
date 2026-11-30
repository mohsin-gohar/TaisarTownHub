# TaisarTownHub — Performance / Inode Optimization Evidence

Branch: `perf/lightweight-frontend`

## Website performance evidence

| Metric | Baseline | Optimized | Status |
|---|---|---|---|
| Main JS (raw) | 534.37 kB (`index-CvxpkrLZ.js`) | 459.37 kB (`index-ChFwpxMl.js`) | **PASS** (−75.00 kB, −14.0%) |
| Main JS (gzip) | 142.67 kB | 126.38 kB | **PASS** (−16.29 kB, −11.4%) |
| `PropertiesListingPage` chunk | in main bundle | 43.76 kB raw / 11.73 kB gzip | PASS |
| `PropertyDetailPage` chunk | in main bundle | 20.56 kB raw / 5.73 kB gzip | PASS |
| `AgenciesDirectoryPage` chunk | in main bundle | 12.57 kB raw / 3.21 kB gzip | PASS |
| Root ZIP | 4.3 MB | 2.3 MB (before final rebuild) | PASS |
| Hero image | 1,071,733 B PNG | 94,312 B JPEG data under existing `image.png` name | PASS (−91%) |
| Hero slides | 371,511 / 425,933 / 636,660 / 562,364 B | 185,239 / 209,440 / 301,563 / 282,377 B | PASS (~50%) |
| og-image / logo | 122,256 / 31,740 B | 100,129 / 20,813 B | PASS |

Code-split public pages use `createLazyRoute` with a 10 s timeout, retry UI, preload, and error recovery — a plain `React.lazy` conversion previously caused stuck Suspense fallbacks and was not reused.

Google Fonts reduced to actually used faces/weights: Cinzel 700, Playfair Display 600/700 (no italics/400), Noto Nastaliq Urdu 400 retained, Plus Jakarta Sans unchanged; `display=swap` and required preconnects kept.

## Tests actually run
- TypeScript `tsc --noEmit`: PASS
- Unit tests: **165/165 pass**
- Vite production build + 29-page prerender: PASS
- `check:bundle`: PASS — 20 public chunks scanned (lazy chunks included explicitly)
- New `lazy-routes.spec.ts`: **5/5 pass** (direct load, SPA nav/back/forward, failed chunk retry, stalled chunk timeout, prerendered shell)
- Existing `public-pages.spec.ts`: **20/20 pass** on production preview
- Demo build and staging base-path build: PASS
- Lighthouse desktop/mobile: **NOT RUN** (to be run against live production build where available)

## Hostinger inode / disk audit

Baseline screenshot: **440,000 / 400,000 inodes** (~40K over), **10.83 GB / 20 GB** disk.

Direct filesystem count via File Manager terminal:

- `private_taisar_source/` total: **369,061 files**
- Breakdown before cleanup included multiple redundant extracted backups:
  - `pre_deploy_backup_20261130100716`: 44,127
  - `pre_deploy_backup_final`: 44,127 (kept as one valid extracted rollback copy)
  - `public_html_backup_20261130062224`: 36,560
  - `public_html_backup_20261130062659_full`: 44,130
  - `public_html_backup_20261130062950_full`: 15,150
  - `root_backup_before_release`: 34,289
  - `root_backup_final`: 44,135
  - `root_backup_final2`: 20,247
  - `root_backup_final3`: 32,138
  - `TaisarTownHub` (source, kept): 46,881
  - `taisartownhub-backend` (deployed Laravel app, kept): 6,974
  - staging backups: 99 each (kept)
  - two `.tar.gz` archives (kept)

Actions:
1. Verified existing `public_html_full_backup.tar.gz` SHA256 `40d9c58c55c786041d29c94700aa18968e682f44166923be68ecedf49f1942a4`.
2. Verified `public_html_backup_20261130063630_full.tar.gz` SHA256 `9e4b5772f6a1f40f38af829ccde8be94b0077156c313f859b0f3bf7788b62ce1` and confirmed it contains `public_html/` + `staging/` entries.
3. **Removed only redundant extracted backup directories** listed above (explicit paths, no broad deletes, no source/customer/private-env/vendor removal).
4. Preserved `pre_deploy_backup_final` extracted copy and both compressed archives.

Result after cleanup:
- `private_taisar_source/`: **243,893 files**
- Full `domains/taisartownhub.com/` tree: **267,675 files** (comfortably below the 350K target)
- Target of <350,000: **PASS**

## Final deployment evidence (2026-11-30)
- Branch `perf/lightweight-frontend`, commit `af72259236625fa32638b9f3fee3da96403edf59` (pushed).
- Deployed `root-domain-upload.zip` SHA256 `736F938AED216F830F775B0CEF1500B93C4D91CD3FA12FF6D9FC5853FC21DA91`.
- Fresh rollback archive created before deploy: `private_taisar_source/public_html_pre_lazy_backup.tar.gz`, SHA256 `3cddb406caa3c2f7a6baa5751fafb6291d1e8df8782331d3e88c7804e34540e3`.
- Live homepage references new main `index-DEg0CRTw.js` and CSS `index-CFNtSdFc.css`; no stale `index-DvRHIING.js`.
- Live route QA with cache ignored: `/`, `/properties`, `/agencies`, `/maps`, `/gallery`, `/about`, `/contact`, `/login`, `/register` — all 200 (301→200 where prerendered), correct titles, non-empty body, no non-API JS/HTTP errors.
- Lighthouse (live): Accessibility **1.00**, Best Practices **1.00**, SEO **1.00**, 0 reported failures. Performance category was **NOT RUN** by the available Lighthouse tool, so LCP/TBT/CLS/INP/Performance score are **NOT VERIFIED**.

## Limits
- Dashboard resource widget was stale/cached at 440K immediately after cleanup; direct filesystem count (267,675 domain files) is the source of truth used here.
- Cross-browser / real-device visual QA and Lighthouse performance metrics: **NOT VERIFIED**.
- Backend/API-dependent E2E failures (32) are due to absent local API / `api.taisartownhub.com` DNS failure; none involve changed public routes.
