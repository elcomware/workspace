# M4 · Delivery route-family entry points

## What I did

Split default portfolio and selected project page entry points without introducing URL or data contract changes. Select project entry only for actually visible, matched project. Foreign, absent or empty selection retains legacy portfolio fallback; same component partial requests remain partial and stale component gets full response.

## Checks

- Exact hosted PR #259 source 456018fe790ead9eaea154e5b04c027467f70474, [run 51303792107](https://github.com/elcomware/workspace/actions/runs/51303792107): success. Pest 24 skipped, 740 passed (16625 assertions); PHPStan [OK] No errors; Pint PASS 1708 files; VP 925 formatted, 453 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. SSR, TypeScript and fresh PostgreSQL successful.
- Integrated local SQLite 749 passed, 24 expected skips, 17,282 assertions. Compatible focused PG 25 passed, 1,173 assertions.
- Actual EN 1440 and FR 390 isolated PostgreSQL Inertia portfolio → visible detail → portfolio; invalid/foreign coverage in existing regression tests; preserved scope and no unexpected writes or overflow.

## Screenshots

EN desktop and FR mobile route family actual screenshots locally captured. Final release all-state/width review pending.

## Self-review against the guide

Same controls and permissions, no duplicated menu or fallback route. Shared shell and canonical formatting unchanged.

## Data

No migration, real data, provider call or live mutation. Synthetic login/preferences only.

## Speed

Default Delivery route chunk reduced from approximately 209 KB raw/70 KB gzip to 21 KB/8.5 KB in the integrated build. Final local actual mobile initial transfer 246,163 JS bytes; CSS separately optimized. No DB change in this slice.

## Questions and gaps

Final report-only CI; integrated asset size and real staging host acceptance remain open.
