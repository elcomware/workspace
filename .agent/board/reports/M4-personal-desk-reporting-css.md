# M4 · Personal desk entry and Reporting styles

## What I did

Split the personal desk entry from assigned Delivery work while retaining the same routes, view, filters, authorization, saved-task behavior and server-controlled scope. Load Reporting CSS with its route owner, including the statically allowlisted initial stylesheet links before hydration.

## Checks

- Red: three expected regression failures for the previous entry and missing stylesheet links. Green: 13 tests, 274 assertions; SSR build, TypeScript, scoped VP, Pint and PHPStan passed.
- Exact source `f955fe85b1fa7b177a805992f5a009ce5bae5eff`: [hosted CI 51314894347](https://github.com/elcomware/workspace/actions/runs/51314894347), job success.
- Actual synthetic direct browser visits: 16 states, English 1440 light and French 390 dark; 108 element observations with 22 computed properties. Candidate hydrated styles equal baseline, and candidate first-paint styles equal hydrated. Personal → assigned → personal navigation exercised.
- Expanded actual browser: English/French, light/dark, 1440/1180/390 widths; three populated views per combination. Created a private personal item through the dialog, verified the private note was absent from its list, changed status to Done through the actual UI (HTTP 200) and observed the persisted state after reload. No production or shared task writes.

## Screenshots

Inspected all 36 expanded screenshots (personal list, personal board, Reporting), plus eight direct baseline/candidate screenshots. No observed clipping or overflow in this matrix. Full application-wide visual acceptance remains open.

## Self-review against the guide

No duplicated navigation, new data contract, or client-side authorization. The assigned-work entry and Reporting content remain unchanged. Existing translations, keyboard controls and personal task privacy preserved.

## Data

No migrations or seed changes. All browser writes were confined to disposable synthetic PostgreSQL data.

## Speed

Actual 500-row local HTTPS PostgreSQL/Redis mobile run: 15/15 cold visits; CLS 0 throughout. Bytes encoded by the actual HTTP server:

| Route    |     JS |    CSS | p75 LCP |
| -------- | -----: | -----: | ------: |
| Public   | 233654 |  85190 |   420ms |
| Delivery | 246360 | 109052 |   484ms |
| Sales    | 251510 | 101370 |   452ms |
| Finance  | 226068 | 111270 |   368ms |
| My Work  | 254091 | 105423 |   396ms |

My Work JS reduced by 15,123 bytes from the preceding combined baseline. Reporting CSS reduced staff CSS by 1,583 bytes. All five routes now meet the 250 KiB JS target; public and Sales meet the 100 KiB CSS target. Remaining CSS gaps: Delivery 6,652, Finance 8,870, My Work 3,023 bytes. Measured local lab latency, not actual-host performance.

## Questions and gaps

Continue measured CSS ownership optimization and repeat the final integrated budget/browser matrix. This does not establish universal route coverage or production readiness.
