# T14 · Reduce repeated Strategy queries

## What I did

Measured a synthetic authenticated Strategy request at 94 SQL statements, including fifteen single-indicator latest-measurement lookups. The quarterly review agenda now selects the latest actual using one tenant-correlated indexed subquery alongside the indicator query, so the agenda performs two SQL statements for objectives and indicators rather than one statement per indicator. The existing organization/indicator/period unique index supports the lookup. Null and zero remain distinct; latest date, deduplication order, thresholds and agenda limits remain unchanged.

The Direction workspace also independently loaded its full planning history twice and resolved the same units and permission codes repeatedly. It now loads one raw request snapshot and passes it by value to the existing legacy formatter, retaining its organisation-specific role and money filtering. It reuses the same unit list and effective permission codes. No long-lived cache or request state introduced.

## Checks

Test first: agenda query budget expected two, got five with three KPI fixtures. Green verifies the latest value, zero, missing data and two statements. Second test red: two whole-organisation planning history queries expected one. Green verifies one full history snapshot, current plan, legacy goals and ordinary-member access flags. Both tests passed (10 assertions).

| Check            | Result                                          |
| ---------------- | ----------------------------------------------- |
| Pest parallel    | 271 passed; 3,422 assertions; 1 skipped         |
| TypeScript       | Exit 0                                          |
| npm check        | 533 formatted, 367 linted; zero warnings/errors |
| PHPStan          | 0 errors                                        |
| Pint             | Passed                                          |
| Module isolation | 0 refs                                          |
| Token audit      | TOTAL {} dry run                                |

No frontend source or migration changed in this slice.

## Screenshots and browser

Actual seeded Chromium Strategy overview, Reviews and Business units at 1440 all returned HTTP 200 and rendered plan/objective data and ten suggested agenda items. Reviews at 390 had no horizontal page overflow. Private screenshots: strategy-speed-overview.png, strategy-speed-reviews.png, strategy-speed-units.png and strategy-speed-reviews-mobile.png. Mobile review title wraps heavily near the action buttons; this pre-existing visual polish is separate from the data-loader fix.

## Self-review

Retains the legacy response shape and access rules. Tenant predicate is explicit in latest indicator measurement selection. Uses existing index without additional migrations. No persisted values, calculation rules, legal amounts or roles modified.

## Data

Fictional seeded data in disposable PostgreSQL schema only. No real owner database or records accessed.

## Speed

Same scratch database and synthetic account, fresh PHP process per request, measured using actual Laravel HTTP handler and SQL query log (not a network benchmark):

| Route          | Before | After |
| -------------- | -----: | ----: |
| Strategy       |     94 |    58 |
| Business units |     94 |    58 |

36 fewer SQL statements per measured request (approximately 38%). All fourteen sampled workspace routes remained HTTP 200; other query counts were unchanged. Wall-clock times varied with the cloud process and are not claimed as a latency improvement. Target of roughly 30 queries remains open; further repeated directory/role/quote lookups and dedicated list queries need optimisation and tests.

## Questions and gaps

This is one measured T14 query slice. Remaining work includes shared member/role directory batching, Strategy further reductions, dashboard and publishing duplication, list-specific indexes, lazy-loading guard, queued work/cache invalidation, hosting decision, and the rest of the production plan.
