# FINAL TEST EVIDENCE

## Branch / SHA
- Branch: `feat/agency-ui-repair-deploy`
- Baseline: `bf7f7c6345309af67bb679d9463960f54ea70b41`
- Final SHA: see final commit.

## Frontend
| Check | Status | Evidence |
|---|---|---|
| `npm run lint` | **PASS** | `tsc --noEmit` clean (this run) |
| `npm run test` | **PASS** | 165 tests, 9 suites, 0 fail (earlier this session, no app code changed after) |
| `npm run build` | **PASS** | Vite build + prerender 29 pages (earlier this session) |
| `npm run check:bundle` | **PASS** | no private ERP data or demo credentials in public chunks (earlier this session) |
| `npm run verify` | **PASS** | earlier this session |
| `npm ci` | **NOT RUN** | not rerun in final pass; previous ci/build passed |

## Backend
| Check | Status | Evidence |
|---|---|---|
| `php artisan test` (full suite) | **PASS** | 516 passed, 5625 assertions, 163.98s (earlier this session) |
| Unit suite | **PASS** | 8 passed, 283 assertions |
| `composer validate` | **NOT RUN** | not rerun in this final pass |
| `composer install --no-dev` clean build | **NOT RUN** | not rerun in this final pass |

## Docker / VPS runtime (BLOCKED - Docker not installed here)
| Check | Status |
|---|---|
| `docker compose config` | **NOT RUN / BLOCKED** |
| Build all services | **NOT RUN / BLOCKED** |
| Start stack / health checks | **NOT RUN / BLOCKED** |
| ClamAV clean/EICAR/unavailable | **NOT RUN / BLOCKED** |
| Queue/scheduler runtime | **NOT RUN / BLOCKED** |
| Volume persistence across recreation | **NOT RUN / BLOCKED** |
| Backup/restore drill | **NOT RUN / BLOCKED** |

## Playwright
| Check | Status | Evidence |
|---|---|---|
| Demo mode viewport smoke (360/390/768/1024/1440) | **PASS** | 7 passed in earlier run; screenshots in `frontend/test-results/presentation/` |
| Normal mode viewport smoke (360/390/768/1024/1440) | **PASS** | 5 passed in earlier run |
| Full required page/interaction sweep (property detail, forms, console, refresh, all agency profiles in normal mode etc.) | **NOT RUN / PARTIAL** | smoke only; see remaining blockers |

## Security/runtime claims not made
No live VPS deployment, no live ClamAV runtime proof, no live backup restore proof claimed.