# Final Performance, Accessibility & SEO Report

## Evidence available

| Area | Evidence | Status |
|------|----------|--------|
| Frontend bundle | `npm run verify` bundle check OK; main chunk ~531 KB (gzip ~141 KB); Vite warns about chunk size | PARTIALLY VERIFIED |
| Prerender/SEO | 29 pages prerendered; 17 SEO routes configured in `frontend/src/config/seo.ts`; sitemap generated | VERIFIED |
| Lighthouse | Prior baseline: Performance 44, Accessibility 100, Best Practices 96, SEO 100; LCP 13.7 s, TBT 1940 ms | NOT RE-MEASURED |
| Core Web Vitals | No staging measurement in this audit | NOT TESTED |
| Accessibility | Playwright responsive/a11y suites executed in Chromium (101 passed overall); axe-style audit not separately run | PARTIALLY VERIFIED |
| N+1 profiling | Prior Phase 5/6 reports identified `MapController::reorder()` loop; no new systematic profiling | PARTIALLY VERIFIED |
| Load testing | No load test executed | NOT TESTED |

## Known performance gap

Lighthouse Performance 44 / LCP 13.7 s / TBT 1940 ms remain from the earlier baseline and were **not** re-measured or fixed in this pass. Code splitting, image sizing and lazy loading were not implemented here; no improvement is claimed.

## Honest classification

- VERIFIED: prerender count, SEO route configuration, bundle privacy check.
- PARTIALLY VERIFIED: browser responsive/a11y suite subset, bundle size observation.
- NOT TESTED / BLOCKED: Lighthouse re-run, Core Web Vitals, load test, systematic N+1 profiling.

No accessibility or performance score is claimed without a fresh measurement.
