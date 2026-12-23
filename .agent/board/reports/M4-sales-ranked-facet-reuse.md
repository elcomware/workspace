# M4 · Reuse the ranked Sales register for facet counts

## What I did

The Sales Contacts register repeated its canonical ranked register query five times even though the visible IDs were already paginated. PostgreSQL diagnostic on actual synthetic HTTP requests verified all five rank subqueries grow to observed 20–39 ms each at 10,000 contacts, with the combined stats query still negligible. Opt Sales into a single PostgreSQL GROUPING SETS statement for its three fixed unfiltered facets (source, owner, stage). Preserve independent filtered total and page-ID selection, existing search/rank and normalized enquiry lifetime counts. SQLite and every other caller retain legacy individual queries; naturally equal sort keys fall back to their previous single-field read.

## Checks

- Test-first PostgreSQL: expected red, grouped facet query count 0 rather than 1, other payload assertions passed.
- Final SQLite Sales 12 passed, 208 assertions.
- Final PostgreSQL Sales 12 passed, 208 assertions.
- Scoped PHPStan: `{"tool":"phpstan","result":"passed","errors":0}`; Pint applied.
- Independent source review approved fixed literal identifiers, masks, filters, ranking, null/empty and tie fallback.

Exact hosted CI and matched HTTP repeat remain required.

## Screenshots

No visible UI or copy changes. Regression compares exact facet results and page IDs between grouped and fallback queries.

## Self-review against the guide

No hardcoded user data or new dependency. Fixed query identifiers ensure opt-in cannot add arbitrary grouping SQL. No global cache, permissions or cross-module data changes.

## Data

No migrations or seeders. Disposable synthetic PG and SQLite only.

## Speed

Prior exact main `fd8d436c18ac7a6c613d7a693c9a95144c279acd` source used same Sales ranked queries as 10k baseline. Explicit local PostgreSQL read-only EXPLAIN ANALYZE, BUFFERS, TIMING OFF, 3 sequential authenticated requests per tier with OPcache active, outside timed workloads. At 500 contacts the five rank statements each executed in 1.3–3.4 ms; at 10,000 they each executed in 19.8–27.3 ms (actual observed statement elapsed 20–39 ms); stats 0.03–0.04 ms. No bind values or raw customer data logged. Regression asserts three ranked statements on PG rather than five and five unchanged SQLite. Measure exact candidate 500/10k 1/5/20 under same HTTPS workload. No latency claim without those results.

## Questions and gaps

Mixed production opportunity/enquiry volume, other routes, final soak and host staging remain open. Large-tier p95 target is not yet confirmed.
