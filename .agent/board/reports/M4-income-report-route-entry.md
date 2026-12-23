# M4 · Bounded Income Statement entry

## What I did

Select the standalone Income Statement component only when the already-authoritative Finance props identify the normal income report. Other views and exceptional data shapes retain the established report entry. Extract the report switcher into a shared component while keeping the Income Statement itself, route, scoped entity, data loaders and permissions unchanged. Update diagnostic component allowlists.

## Checks

- Red: routing regression 11 passed, 2 failed, because the old component was returned. Green SQLite: 13 passed, 633 assertions; SSR build, TypeScript, scoped VP (3 files, no warnings/errors), PHPStan (0 errors) and Pint passed.
- Exact source `69bfb3fe248e96e33fb6214866978e01ab6e4b8d`: [hosted CI 51312627907](https://github.com/elcomware/workspace/actions/runs/51312627907), every job step successful, including fresh PostgreSQL.
- Actual EN 1440 light and FR 390 dark loopback HTTP disposable browser: income → balance sheet → income, both actual reports settled; entity preserved, canonical URL, browser history restored, zero page errors. No financial writes. Initial screenshot had only the loading view; recaptured after the new report's actual period facts became visible.
- Actual 500-row synthetic HTTPS PostgreSQL/Redis mobile budget: 15/15 cold visits, CLS 0.

## Screenshots

Inspected settled Income Statement and Balance Sheet in EN desktop/light and FR mobile/dark. Other report views stay on their existing route component; full report and screen matrix remains a release gate.

## Self-review against the guide

Unchanged report contents, responsive controls, translations, permissions, selectors and financial logic. No deferred timer or fallback added. Tests also exercise normal/default/duplicate view values, stale partial components, switching back to other views, authorization and organization isolation.

## Data

No migration or seed changes; disposable synthetic test data only.

## Speed

Combined local candidate includes the separate route-owned stylesheet optimization. Before versus after, actual gzip HTTP encoded Finance JS 276270 → 225964 bytes (50,306 fewer, below 250 KiB). Finance CSS 113852 → 112853 bytes, still over 100 KiB. Finance mobile p75 LCP 388ms, CLS0. Three samples at 390px for each of five routes. No claim of production latency.

Other measured encoded JS/CSS: public 233547/85190, Delivery 246252/110635, Sales 251402/102953, My Work 269214/107006. Remaining staff CSS and My Work JS budgets stay open.

## Questions and gaps

No actual host performance or universal report acceptance claimed. Integrate exact source and rerun the final combined candidate.
