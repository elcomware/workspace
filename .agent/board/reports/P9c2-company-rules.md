# P9c.2 · Versioned company scorecard rules

## Delivered

Record one strategic plan and explicit covered calendar year, with a frozen inventory of available annual anchors and selected indicators across them. Assign each metric to one pillar, domain and function; global weights validate through the exact B4W scorer. Persist append-only rule revisions, strict compare-and-swap and tenant/plan/year/anchor/objective/indicator scope with composite foreign keys. Recorded company indicators cannot be relocated silently; a clear validation directs the user to a new indicator. Baseline and target values remain pinned to their rule version.

Bounded recursive ancestry reads (maximum 33 rows per metric) reject parent and child overlap, cycles, missing ancestry and concurrent reparenting; locks are scoped to selected metrics and their ancestors, not the tenant's entire indicator table. Limit 300 available anchors, 30 selected anchors and 300 metrics. A subset remains explicitly scoped, not whole-company coverage.

## Verification

Red service and relocation guard tests; green SQLite and PostgreSQL 17 company/annual/contribution regression each 3 tests, 155 assertions. Tests include foreign plan, wrong year/pillar, non-manager, stale revision, direct immutable edit, forged indicator/anchor, recursive overlap, cycle and missing parent, and equal query count for 3 versus 30 metrics. Full PHPStan and Pint passed. French and English validation keys included.

## Limits

No publication or external exposure. Company score claims must additionally capture a scoped, consistent evidence snapshot and independently reviewed release. Calendar year is explicit and not confused with a fiscal period.
