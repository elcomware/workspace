# M4 · Reuse the visible Delivery project graph

## What I did

The ordinary and mine portfolio lists already fetch the visible project, task and baseline relationship graph, then the portfolio metrics reader hydrates the same graph a second time. Pass the verified request-local Eloquent collection through an internal typed result, load only missing phases, and preserve the existing direct-array service and standalone metrics APIs. Selected, board, control, client, capacity and timeline views retain their previous data path. No shared cache or authorization changes.

## Checks

- Red: actual 2 project hydration queries vs expected 1, 17 assertions.
- Green: SQLite graph test 1 passed, 45 assertions. Exact rendered metrics matched the previous independent read.
- PostgreSQL graph, cost-scope and project setup: 3 passed, 130 assertions.
- Scoped Pint applied and scoped PHPStan passed (0 errors) after representing ID keys with explicit string prefixes. Final SQLite graph rerun passed 1/45; PostgreSQL 3/130 pre-prefix equivalent guard. Whole repository CI remains required. Independent graph scope/metrics review approved.

## Screenshots

No rendered props or UI changed in this slice. Authenticated graph regression asserts existing selected and unpaginated views.

## Self-review against the guide

No visual, text, financial math, permission or schema changes. Only the admitted same-organization visible IDs can reuse models with loaded tasks and baselines. A scope mismatch uses the existing standalone read.

## Data

No migrations or seeders; isolated test fixtures only.

## Speed

The failing test measured duplicate model hydration families, not an unrelated global query count. It now proves one project, one task, one baseline and one phase eager hydration, with unchanged normalized metrics on the same visible page. This removes three known duplicate statements; matched HTTP remeasurement remains required.

## Questions and gaps

The 30 SQL target and bounded cost/ancillary relationship work remain open. No claim of production readiness.
