# FINAL DEMO DATA SAFETY REPORT

## Status
**PASS (code-level guards + automated tests). BLOCKED for full live-browser proof.**

## Branch / SHA
- Branch: `feat/agency-ui-repair-deploy`
- Code HEAD at audit: `92c55cf08d1ce71ef657da08737ad48afdf5f87b`
- Final SHA: see final git HEAD in `FINAL_AGENCY_PRESENTATION_REPORT.md` / git log.

## Configuration contract
- `VITE_APP_MODE=production`
- `VITE_PUBLIC_DEMO_DATA=true` only for dedicated presentation Preview
- `VITE_DEMO_PIN` empty
- Production: `VITE_PUBLIC_DEMO_DATA` false/unset

## Inspected files
- `frontend/src/config/appMode.ts`
- `frontend/src/data/publicPresentationDemo.ts`
- `frontend/src/services/api.ts`
- `frontend/src/context/AppContext.tsx`
- `frontend/src/pages/AuthFlowPages.tsx`
- `frontend/src/App.tsx`
- `frontend/src/components/public/AgenciesDirectoryPage.tsx`
- `frontend/src/components/public/AgencyProfilePage.tsx`
- Public write paths (fetch/axios/XHR/sendBeacon audit)

## Implemented controls
1. **Flag isolation**: `PUBLIC_DEMO_DATA` from `VITE_PUBLIC_DEMO_DATA`, independent of `APP_MODE`.
2. **Critical API_BASE_URL bug fixed**: when `!API_BASE_URL`, `getPublicProperties()` returns `PRESENTATION_PROPERTIES` only if `PUBLIC_DEMO_DATA`; otherwise `null`. No silent `initialProperties` fallback.
3. **Catalog guard**: `getCatalog()` returns static catalog only when `PUBLIC_DEMO_DATA`; otherwise `null`.
4. **Agency/property fetch fallbacks**: `getPublicAgencies/getFeaturedAgencies/getPublicAgency` return demo data only when `PUBLIC_DEMO_DATA`; otherwise `null`.
5. **Centralized write guard**: `apiFetch` blocks all non-GET/HEAD/OPTIONS requests when `PUBLIC_DEMO_DATA` is true, returns 403 JSON `{ demo_blocked: true, message: "Demo presentation only — no information was submitted." }`, and dispatches `tt-demo-blocked` window event.
6. **UI toast**: `AppContext` listens for `tt-demo-blocked` and shows info toast.
7. **Inquiry guard**: `AppContext.submitInquiry` blocks in demo mode with “Demo presentation only — no message was sent.”
8. **Auth flow guards**: `AuthFlowPages` reset-password/verify-email direct fetch paths blocked in demo mode with user message.
9. **Demo dataset**: frontend-only `publicPresentationDemo.ts`; agencies Rise Ground, Taisar Estates, Scheme 45 Realty; `is_demo:true`, `verification_status:'unverified'`, no fake phone/WhatsApp/website, SAMPLE/DEMO labels, listing counts match displayed sample listings.

## Direct-write bypass audit
- Searched frontend src for `fetch(`, `axios`, `XMLHttpRequest`, `sendBeacon`, write methods.
- Direct fetches outside `api.ts` only in `AuthFlowPages.tsx` (now guarded) and test file. No axios/XHR/sendBeacon found.
- `api.ts` raw fetches reviewed: all GET/read endpoints (health, dealers, properties, agencies, maps, google redirect, etc.). No raw write bypass found.
- Writes routed through `apiFetch` are centrally blocked in demo mode.

## Automated tests added
- `frontend/src/services/demoDataSafety.test.ts`:
  - apiFetch blocks non-read requests in demo mode
  - public getters do not return static demo data when flag off
  - no direct fetch/axios/XMLHttpRequest outside api service and guarded auth flow pages
  - presentation demo dataset marked/labeled, no fake contact/verification claims
  - inquiry submission blocked in demo mode in AppContext

## Test evidence
- `npm run test`: **PASS** — 165 tests, 9 suites, 0 fail (includes 5 demo safety tests).
- Demo-mode Playwright smoke: **PASS** — banner and sample agencies visible, 3 agency profiles show demo labels.
- Normal-mode Playwright viewport smoke: **PASS** — 5 viewports, no horizontal overflow on public pages. (No demo banner assertion in this spec; full normal-mode no-demo-data assertion not browser-automated here.)
- Build dual-mode: **PASS/OBSERVED** — demo build contains demo strings; normal build also contains demo data module strings in JS bundle (static import), but runtime guards prevent display when flag off. Not a runtime leak; bundle-string presence noted.

## Risks / remaining
- **NOT RUN**: full browser network capture proving zero backend writes for every public form (saved search, favorite, register, login, newsletter, property submission) in live demo session.
- **NOT RUN**: full normal-mode browser proof that no fictional data appears when API fails/missing.
- `FavoriteHeart` uses localStorage (local-only, no backend write) — acceptable.
- Bundle contains demo module strings even in normal build; runtime-gated. Consider code-splitting/demo chunk isolation if stricter bundle hygiene required.
