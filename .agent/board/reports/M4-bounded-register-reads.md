# M4 · Bounded register reads

## What I did

Reduce duplicate Sales filtered-rank and Delivery summary/facet reads in the shared TableQuery, only on fixed opt-in projections. Legacy SQLite path and ties remain unchanged. Two source callers, two regression suites.

## Checks

- Exact standalone SQLite 6 passed, 240 assertions.
- Integrated compatible PG 25 passed, 1,173 assertions, including both regression suites; whole integrated SQLite 749 passed, 24 expected skips.
- Whole PHPStan 0; Pint, TypeScript, VP, module refs and tokens passed on integrated local overlay.
- Hosted PR #253 source head a1eeae910ee5e5e8d565c2b5b10509c2645f7728, run https://github.com/elcomware/workspace/actions/runs/51301691118: green. Pest 24 skipped, 738 passed (16506 assertions); PHPStan [OK] No errors; Pint PASS 1708 files; VP 922 formatted, 452 lint clean; 0 refs, TOTAL {} dry run, Media storage is healthy. SSR/TS and fresh PostgreSQL also passed.

## Screenshots

Actual synthetic Delivery and Sales workload; actual Finance/Delivery EN desktop and FR mobile transitions tested. No visual component changes in this slice.

## Self-review against the guide

No user-supplied SQL identifiers; fixed projection/shape, preserved escaped search, sorting, clamping, filters, tenant scope and count semantics. No cache or persisted aggregate.

## Data

No migration or real data. All queries read synthetic PostgreSQL or SQLite. No direct financial posting or mutations.

## Speed

Delivery p95 query count 30 across 25/500/10,000 rows at 1/5/20 concurrent DB sessions; rare query 31 proven additional sessions-table access, not domain duplicate. Additional 900 timed requests ran without errors. Sales grouped/filter rank statements reduced from three to two on PG. Actual final warmed DB runtime 20-concurrent tiers p95 Delivery 309.641/283.042/337.513ms. Overall mixed soak 46,443/46,443 valid requests, p95 339–364ms before the final narrow query slice. Not a network/production guarantee.

## Questions and gaps

Report-only final CI, integration and staging host rehearsal remain open.
