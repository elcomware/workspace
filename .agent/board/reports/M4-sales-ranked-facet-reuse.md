# M4 · Reuse the ranked Sales register for facet counts

## What I did

The Sales Contacts register repeated its canonical ranked register query five times even though the visible IDs were already paginated. PostgreSQL diagnostic on actual synthetic HTTP requests verified all five rank subqueries grow to observed 20–39 ms each at 10,000 contacts, with the combined stats query still negligible. Opt Sales into a single PostgreSQL GROUPING SETS statement for its three fixed unfiltered facets (source, owner, stage). Preserve independent filtered total and page-ID selection, existing search/rank and normalized enquiry lifetime counts. SQLite and every other caller retain legacy individual queries; naturally equal sort keys fall back to their previous single-field read.

## Checks

- Test-first PostgreSQL: expected red, grouped facet query count 0 rather than 1, other payload assertions passed.
- Final SQLite Sales 12 passed, 208 assertions.
- Final PostgreSQL Sales 12 passed, 208 assertions.
- Scoped PHPStan: `{"tool":"phpstan","result":"passed","errors":0}`; Pint applied.
- Independent source review approved fixed literal identifiers, masks, filters, ranking, null/empty and tie fallback.

Exact hosted CI remains required; matched HTTP run completed as noted below.

## Screenshots

No visible UI or copy changes. Regression compares exact facet results and page IDs between grouped and fallback queries.

## Self-review against the guide

No hardcoded user data or new dependency. Fixed query identifiers ensure opt-in cannot add arbitrary grouping SQL. No global cache, permissions or cross-module data changes.

## Data

No migrations or seeders. Disposable synthetic PG and SQLite only.

## Speed

Prior exact main `fd8d436c18ac7a6c613d7a693c9a95144c279acd` source used same Sales ranked queries as 10k baseline. Explicit local PostgreSQL read-only EXPLAIN ANALYZE, BUFFERS, TIMING OFF, 3 sequential authenticated requests per tier with OPcache active, outside timed workloads. At 500 contacts the five rank statements each executed in 1.3–3.4 ms; at 10,000 they each executed in 19.8–27.3 ms (actual observed statement elapsed 20–39 ms); stats 0.03–0.04 ms. No bind values or raw customer data logged. Regression asserts three ranked statements on PG rather than five and five unchanged SQLite. Exact candidate `f43fb6253c43e78cea84b94d67205588146f764f`, exact rebuilt assets manifest SHA256 `3f4b0e07cadab9e7d3dcc11820bb66af3ba5d079d0a48c9c60bb0aef9d4ad727`, same HTTPS/PG/Redis and OPcache: all 600 timed requests passed. At 500 contacts, 1/5/20-client p95 90.014/98.784/299.126ms vs 91.125/113.224/367.602ms; at 10,000, 151.237/197.921/498.133ms vs 259.100/255.700/704.779ms. SQL30→28 at both tiers and all concurrency groups; response bytes unchanged. Local 20-client 10k p95 is just under 500ms, not a stable production guarantee; repeat integrated workload and 10-minute soak required. No cache or index changes.

## Questions and gaps

Mixed production opportunity/enquiry volume, other routes, final soak and host staging remain open. Large-tier p95 target is not yet confirmed.
