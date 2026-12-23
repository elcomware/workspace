# M4 · Route-owned locale and portal styles

## What I did

Moved the locale-builder and client portal styles from global application CSS into their route owner imports. An explicit initial-page manifest allowlist links their static CSS dependencies before hydration, without arbitrary component paths or dynamic imports. The portal's redundant card gap rule was removed because each affected card already uses the shared card gap; matched computed style tests confirmed the previous hydrated appearance is preserved.

## Checks

- Red/green WebsiteStylesTest: 2 tests, 10 assertions, confirming allowlisted owner entries and ordered static dependency CSS.
- Exact source `554b9e1ab88de76969f040e38678a4c6f6e69607`: [hosted CI 51311104795](https://github.com/elcomware/workspace/actions/runs/51311104795), all job steps success (SSR build, VP, TypeScript, PHPStan, Pint, Pest, module and token rules, fresh PostgreSQL).
- Actual direct visits: 28/28 EN desktop and FR dark phone states (JavaScript enabled/disabled), 348 element observations with 22 computed properties. Candidate hydrated styles equal fixed baseline; candidate first-paint styles equal hydrated. Earlier comparison detected portal gaps of 9.6 vs 11.2px and was corrected before the final run.
- Local 500-row HTTPS PostgreSQL/Redis synthetic Chromium budget: 15/15 cold mobile visits, CLS 0 throughout. p75 LCP public 420ms, Delivery 424ms, Sales 384ms, Finance 348ms, My Work 384ms. This is a lab comparison, not measured production latency.

## Screenshots

Inspected seven routes per locale and size in actual browser contact sheets: locale builder, client home, project overview, file review, messages, invoices and support. EN 1440 light and FR 390 dark. No screenshot-derived claim for every other route or modal.

## Self-review against the guide

No visual redesign or new controls. Observed layout and localized controls preserved, with the same initial styles even before JS. Whole application size/theme/role matrix remains open.

## Data

No migrations, seed changes, data edits, or real provider actions.

## Speed

Compared with the preceding public/route CSS optimization, staff encoded CSS reduced a further 7,187 bytes per tested route. Actual encoded bytes after the change:

| Route    |     JS |    CSS |
| -------- | -----: | -----: |
| Public   | 233436 |  85190 |
| Delivery | 246140 | 110635 |
| Sales    | 251291 | 102953 |
| Finance  | 276270 | 113852 |
| My Work  | 269098 | 107006 |

Public meets 250 KiB JS / 100 KiB CSS targets; staff CSS remains above target (Sales by 553 bytes), Finance and My Work JS remain above target. No SQL or cache change.

## Questions and gaps

Further measured route-local reductions and final integrated browser/performance retest are needed. This slice is stacked on the independently verified SSR file-link correction; merge that first. No universal first-paint or production hosting certification.
