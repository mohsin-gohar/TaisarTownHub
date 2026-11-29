# FINAL — UI/UX Mission Phase 1 — Agencies Live Failure: Actual Root Cause Report

**Mission:** Full website UI/UX redesign + functional repairs + live Vercel deployment (frontend priority: agency feature).
**Phase:** 1 — source + live inspection of the failing agencies experience.
**Date:** 2026-11-30
**Live URL under test:** https://taisartownhub.vercel.app
**Intended API base:** `https://api.taisartownhub.com`
**Branch context:** `chore/exhaustive-audit-docs-cleanup-20261130` (@ `7c504ab`) carrying frontend-only repair work.

## 1. Symptom (observed live)

- `https://taisartownhub.vercel.app/agencies` rendered the error state:
  > "Could not load agencies right now."
- The live network trace showed the browser issuing:
  - `GET https://taisartownhub.vercel.app/api/agencies?sort=name&page=1&per_page=12`
  - `GET https://taisartownhub.vercel.app/api/agencies/featured?limit=6`
- These are the Vercel rewrite targets, not direct API calls.

## 2. What was inspected (source)

- `frontend/src/components/public/AgenciesDirectoryPage.tsx` — filters (`search`, `city`, `hasListings`, `sort`), `load()`, error state, cards, pagination, empty state, refresh.
- `frontend/src/components/public/AgencyProfilePage.tsx` — profile fetch, listings, quick-view modal, contact scroll.
- `frontend/src/services/api.ts` — `getPublicAgencies`, `getFeaturedAgencies`, `getPublicAgency`, `API_BASE_URL` fallback chain.
- `frontend/.env*`, `frontend/vite.config.ts` — API base configuration.
- `vercel.json` — rewrite rules.
- `backend/app/Http/Controllers/Api/AgencyController.php` — `index`, `show`, `publicAgencyPayload`, `publicListingPayload`.
- `backend/routes/api_definitions.php` — public agency routes.

## 3. Confirmed findings

### 3.1 Root cause (actual): backend unreachable at the intended API host

- `vercel.json` rewrites `/api/:path*` → `https://api.taisartownhub.com/api/:path*`.
- The live frontend therefore calls the Vercel domain (`taisartownhub.vercel.app/api/...`), which Vercel forwards to the backend host.
- `https://api.taisartownhub.com` was observed as **NXDOMAIN** (backend host not resolving).
- Result: every public agencies request through the Vercel rewrite failed before reaching application code → frontend error state → "Could not load agencies right now."

**Conclusion:** the agencies failure was a deployment/infrastructure wiring problem (backend host DNS/unavailability), **not** a UI card rendering bug and **not** a frontend fetch-shape bug at the time of observation.

### 3.2 Secondary frontend defect (found in source, fixed in Phase 2)

- `AgenciesDirectoryPage` `useEffect` dependency array was `[sort, hasListings]` only, so typing in **Search agency** or changing **City** did not trigger a refetch.
- Fix applied: deps changed to `[search, city, hasListings, sort]` (with the existing lint suppression for the imperative `load`).

### 3.3 Secondary frontend defect (found in source, fixed in Phase 2)

- Agency cards had an in-flow "View agency profile" button but no whole-card accessible control; added a stretched, keyboard-focusable (`focus-visible` ring) anchor over the card while keeping the WhatsApp action independent and clickable (z-index layering preserved).

### 3.4 Secondary frontend defect (found in source, fixed in Phase 2)

- `AgencyProfilePage` treated a failed API call (`null` body) and a genuine "agency not found" response identically, rendering "Agency not found".
- Fix applied: added an explicit `failed` state with a "Try again" recovery action; only a validated payload without `agency` (or `success === false`) now renders the not-found state.

## 4. Evidence / non-evidence statements

- Live symptom: observed via browser session (error text + network calls).
- Backend NXDOMAIN: previously observed during the audit; re-confirmed in the live inspection context.
- Frontend fixes: source-level, typecheck (`tsc --noEmit`) PASS after edits.

## 5. Phase 1 verdict

- **Actual root cause of the live agencies failure:** backend at `https://api.taisartownhub.com` unreachable (NXDOMAIN) → Vercel `/api` rewrite failure → public agencies fetch failure → error state.
- UI attractiveness was never the cause; the mission constraint "only attractive cards would not fix it" is confirmed.
- Remaining mission dependency: bring the backend API host online / repoint rewrite target, then re-verify live agencies data.

## 6. Phase 1 exit criteria met

- [x] Live failure reproduced/observed.
- [x] Source inspection completed for directory, profile, api service, env, vercel rewrite, backend controller/routes.
- [x] Actual root cause isolated (backend host unreachable).
- [x] Secondary frontend defects identified and fixed (filter refetch deps, card accessibility, error-state discrimination).
- [ ] Backend host restored/unreachable resolved (owner/provider action; not performed by auditor).
