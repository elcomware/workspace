# M4 · Batch jurisdiction account ancestry reads

## Scope

A real Finance chart cold request loaded the same reference table once per inherited pack (framework, region, country). Group the single bounded query by pack and retain the framework-to-country overlay order, including nearest-pack overrides and natural account ordering. If a pack contains multiple dated rows for one code, retain the identical legacy single-pack query for that pack only, rather than invent a date precedence rule. No financial balances, transactions, statutory rates, reference values, cache invalidation rules or permissions changed.

## Checks

- Red: isolated SQLite regression found three account catalogue queries when one was expected. Synthetic regional and country overrides, sibling-only rows and natural order are explicit assertions. Independent review identified the dated same-code ambiguity. A second red test expected a two-query fallback and observed one; the correction now matches the legacy per-pack lookup for duplicates.
- Green: 21 SQLite tests / 291 assertions for jurisdiction features and chart; 17 PostgreSQL tests / 208 assertions for packs, review and chart. First broad PostgreSQL run included four screen tests designed to require SQLite :memory: and failed solely on that explicit precondition; they passed in SQLite and were not changed. The isolated PostgreSQL rerun excluded those four SQLite-only fixtures.
- Same seeded PostgreSQL read-only kernel measurement, compared to #174: chart 33 → 31 SQL queries. All ten actual Finance sections and four report subviews remain HTTP 200; other query counts unchanged. The chart cold count still exceeds the 30-query target.
- Separate disposable PostgreSQL + actual local Redis runtime with dedicated testing database, storage, credentials and cache namespace: chart cold 31 and warm 24 queries, identical 233,792-byte payload. These two samples establish real cache use, not p95 or production performance. The existing freshcheck database continues to force array caching; its guard was not changed or bypassed.
- PHPStan and Pint verified; exact candidate independent review and hosted CI required.

## Remaining

Broader latency/concurrency, Redis invalidation and query-volume targets remain explicit M4 acceptance gates; the distinct all-time versus as-at chart balance queries cannot simply be combined because their time and currency semantics differ.
