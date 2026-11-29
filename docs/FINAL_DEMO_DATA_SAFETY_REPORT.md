# FINAL DEMO DATA SAFETY REPORT

## Safety goal
Fictional presentation data must exist only in React frontend and only when `VITE_PUBLIC_DEMO_DATA=true`. Normal production must not silently show fake data.

## Implemented
- Added `PUBLIC_DEMO_DATA` in `frontend/src/config/appMode.ts`, sourced from `VITE_PUBLIC_DEMO_DATA`.
- `APP_MODE` remains independent; presentation intent is `VITE_APP_MODE=production`.
- Created `frontend/src/data/publicPresentationDemo.ts` for fictional agencies/properties.
- Gated `getPublicProperties`, `getPublicAgencies`, `getFeaturedAgencies`, `getPublicAgency` fallbacks in `frontend/src/services/api.ts` behind `PUBLIC_DEMO_DATA`.
- When `PUBLIC_DEMO_DATA` is off, API failures return null (truthful error state path).
- Demo agencies are `verification_status: unverified`, `phone:null`, `whatsapp:null`, `is_demo:true`.
- Demo contact/inquiry submission blocked in `AppContext.submitInquiry` when `PUBLIC_DEMO_DATA` is true; shows “Demo presentation only — no message was sent.”
- Persistent banner: `PRESENTATION DEMO — Sample agencies and property information for demonstration only.`

## Vercel env
- `VITE_PUBLIC_DEMO_DATA=true` set for **Preview** environment only (CLI add).
- No Production env change made for `VITE_PUBLIC_DEMO_DATA`.

## Risks / remaining checks
- Need automated tests proving no demo data appears when flag off/unset.
- Need automated tests proving demo banner/labels appear when flag on.
- Need audit for any other forms that may POST to backend in demo mode (saved searches, registrations, etc.).
- Demo dataset is frontend-only; ensure no admin/ERP screens expose it.
