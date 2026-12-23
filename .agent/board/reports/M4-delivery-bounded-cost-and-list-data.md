# M4 · Bound portfolio costs and load only list data

## What I did

Portfolio list reads must use the visible admitted project IDs. Scope charter, approved-change and posted-expense reads to that set without altering the prior debit-credit sum, posted/category filters, actual date grouping or journal-title authority. Add an explicit Finance contract method for scoped expense reads, retaining existing all-organization compatibility. Empty scoped pages return no charter, change or expense SQL. Ordinary paginated portfolios load summary task, baseline and deliverable/version facts, not team, sprint, dependency, forecast or version-comment detail; all selected or unpaginated modes retain the full relationship graph. Published-version count and exact visible metrics remain intact.

## Checks

| Check                          | Real evidence                                                                                                                                                                |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Scoped Finance test-first      | Red undefined scoped API, green positive posted/draft/offsetting-credit evidence, SQLite 1/13.                                                                               |
| Portfolio scope test-first     | Red 14 assertions, charter SELECT had no project ID constraint. Green normalized metrics, positive 10 time + 21.5 expense + 50 adjustment, title access, empty-scope no SQL. |
| Detail-only eager test-first   | Red 44 assertions, populated project-member query on ordinary list.                                                                                                          |
| SQLite list/graph/cost/setup   | 5 passed, 199 assertions; bounded cost suite 4/82.                                                                                                                           |
| PostgreSQL all scoped Delivery | 6 passed, 212 assertions.                                                                                                                                                    |
| Scoped PHPStan                 | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                            |
| Scoped Pint                    | Passed (formatting applied).                                                                                                                                                 |
| Actual Chromium                | EN1440 light and FR390 dark ordinary and selected project navigation, filtered-out live finder task, keyboard/focus and no global horizontal overflow or page errors.        |

Independent source review approved the scope, compatibility and existing list consumers. Whole repository exact CI remains required. Matched exact candidate HTTP rerun completed.

## Screenshots

Actual synthetic desktop and mobile normal portfolio and selected project screenshots; filtered finder and keyboard flow repeated. No visual layout changes in this slice.

## Self-review against the guide

No new shared UI, cross-module imports or financial policy. Detail-only compatibility fields on the paginated summary are intentionally empty and are not rendered; selected views restore actual data. No new cache or process-wide state. Current authorized selected-title switch remains identical.

## Data

No migrations or seeders. Balanced synthetic posted and draft records isolated to test databases; no owner development data touched.

## Speed

The scoped expense reader uses one SQL on admitted IDs, none when empty, preserving exact same-day grouped net and title visibility. The portfolio constrains the related queries to the current page instead of hydrating all tenant costs. Five populated detail query families are absent on ordinary list and present on selected detail in the regression. The 10,000-project measured graph candidate previously had 35 SQL and 20-client p95 370.258 ms; exact candidate `7d62fd1788419697befd9a61e69c6b50dae2540a` at same 10,000 rows, OPcache active, 300/300 timed requests succeeded; 1/5/20-client p95 87.308 / 113.614 / 298.698 ms, SQL 35→33, body unchanged 12,975 bytes at 20. The 5 populated family deletions are tested; only two of them produced queries in the synthetic benchmark. The 30-query target remains open despite passing the local latency target. Other workload scale, soak and release acceptance remain open.

## Questions and gaps

Unpaginated timeline/capacity retain their previous broad behavior. No production deployment readiness asserted.
