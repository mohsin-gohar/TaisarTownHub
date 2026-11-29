# FINAL UI/UX TEST EVIDENCE

## Status
**PARTIALLY_VERIFIED** — automated tests and Playwright smoke passed; full manual/browser audit across every required interaction not complete.

## Branch / SHA
- Branch: `feat/agency-ui-repair-deploy`
- Code HEAD: `92c55cf08d1ce71ef657da08737ad48afdf5f87b`
- Final SHA: see final git HEAD.

## Executed checks

| Check | Result | Evidence |
|---|---|---|
| `npm ci` (frontend) | **NOT RUN** in final pass | npm install up-to-date; prior ci during Hostinger build passed |
| `npm run lint` | **PASS** | `tsc --noEmit` clean |
| `npm run test` | **PASS** | 165 tests, 9 suites, 0 fail |
| `npm run build` | **PASS** | Vite build + prerender 29 pages |
| `npm run check:bundle` | **PASS** | no private ERP data or demo credentials in public chunks |
| `npm run verify` | **PASS** | lint+test+build+check:bundle |
| Backend PHPUnit full suite | **PASS** | 516 passed, 5625 assertions, 163.98s (`php artisan test`) |
| Backend Unit suite | **PASS** | 8 passed, 283 assertions |

## Playwright viewport smoke
Spec: `frontend/e2e/presentation-demo.spec.ts` (Chromium, dev server)

### Demo mode (`VITE_PUBLIC_DEMO_DATA=true`, `VITE_APP_MODE=production`)
- 360x800 public pages: **PASS** (/, /properties, /agencies, /about, /services, /contact, no horizontal overflow)
- 390x844 public pages: **PASS**
- 768x1024 public pages: **PASS**
- 1024x768 public pages: **PASS**
- 1440x900 public pages: **PASS**
- Agencies demo banner + sample agencies: **PASS**
- Sample agency profiles (`/agencies/rise-ground`, `/agencies/taisar-estates`, `/agencies/scheme-45-realty`) show demo labels: **PASS**

### Normal mode (`VITE_PUBLIC_DEMO_DATA=false`, `VITE_APP_MODE=production`)
- 360x800/390x844/768x1024/1024x768/1440x900 public pages viewport smoke: **PASS**

Screenshots: `frontend/test-results/presentation/*.png` (local artifacts).

## Not fully covered / NOT RUN
- Property detail page viewport sweep, gallery, related properties, more-from-agency.
- Direct URL refresh for all required routes.
- Demo-blocked form submission network assertion (no backend write) in browser.
- Saved searches/favorites/register/login/newsletter/contact full UI flow in demo mode.
- Console error capture across all pages.
- Mobile menu behavior detailed checks.
- 1024x768 and 1440x900 interactive detail-page checks beyond smoke.
- Accessibility audit (axe) not executed.
- Normal-mode browser proof of no fictional data on API failure/missing API.

## Defects fixed in this run
- Centralized demo write guard in `apiFetch` with user-facing toast event.
- AuthFlowPages direct fetch guarded in demo mode.
- Demo safety static tests added.

## Honest verdict
Not 100% complete. Core demo isolation, backend tests, and viewport smoke have real evidence. Full interactive form/network/console/browser audit remains incomplete.
