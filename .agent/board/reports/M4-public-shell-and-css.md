# M4 · Public shell, SSR and staff asset reduction

## What I did

Separate public stylesheet and shared theme from staff-only CSS, resolve staff shell asynchronously, link allowlisted Vite page dependencies for server-rendered public pages without script execution, preserve local owner styles and remove five redundant staff-global imports. No dependency, lock or workflow changes.

## Checks

- Hosted source PR #266 4bd9dd320e982c4661a62b41eb94162e697d559a, [run 51306678302](https://github.com/elcomware/workspace/actions/runs/51306678302): success. Pest 24 skipped, 748 passed (17281 assertions); PHPStan [OK] No errors; Pint PASS 1712 files; VP 942 formatted, 461 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. SSR, TypeScript and fresh PG passed.
- Local integrated exact 0953 overlay parallel 749 passed, 24 expected skips, 17,282 assertions, 68.035s. Whole clean archive VP 940 formatted, 464 lint clean. Website style contract 1/5 after CSS-only delta. Actual public JS/no-JS EN/FR 24 route states matched baseline heading/computed styles.

## Screenshots

Actual synthetic before/after staff and public routes, 20 snapshots, 132 elements × 21 computed-style attributes identical. 15/20 screenshots pixel-identical; remaining four chart-ring animation phases and one random synthetic document reference were visually reviewed, not CSS regressions. Actual mobile 15/15 final render/interaction samples; all CLS zero. Final role/1180/host matrix remains open.

## Self-review against the guide

Public and staff CSS preserve owning scoped selectors and shared design tokens; no private page or arbitrary asset included by the public SSR allowlist. Preserve canonical public page styles before hydration and graceful no-JS presentation.

## Data

No migrations or real records. Read-only synthetic browser, login/preferences only.

## Speed

Actual local mobile encoded bytes JS/CSS: public 233456/85190, Delivery 246163/117822, Sales 251314/110140, Finance 276296/121039, My Work 269120/114193. Public under 250 KiB/100 KiB target. Staff CSS savings 12341 encoded bytes per route; staff CSS and Finance/My Work JS still over budget. LCP p75 public/Delivery/Sales/Finance/My Work 568/540/396/452/396ms, CLS 0, public menu p75 26.9ms. Local controlled fixture, not production network guarantee.

## Questions and gaps

Final report-only CI and integrated candidate check; remaining staff bundle target and actual staging-host acceptance. No production readiness claim.
