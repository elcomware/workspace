# T12 · Role-aware workspace navigation

## What I did

Existing server permissions now determine whether Legal entities and Country rules appear in the appropriate organization navigation. Empty groups are removed; server authorization still enforces access. Files: HandleInertiaRequests, staff-navigation.ts, global.d.ts, two role/navigation regression tests.

## Checks

- Local integrated exact pre-CSS source: full SQLite 749 passed, 24 expected skips, 17,282 assertions; whole PHPStan/Pint/TypeScript and module/design-token checks clean.
- Compatible focused PostgreSQL integrated slice: 25/25, 1,173 assertions covering navigation and other scoped paths.
- Node agent regression tests total 12 passed (staff navigation included).
- Hosted PR #254 corrected source head e83fd0d08b2b544cfe8e23549d1e08a3b2d75a1e, run https://github.com/elcomware/workspace/actions/runs/51302516778: green. Pest 24 skipped, 736 passed (16417 assertions); PHPStan [OK] No errors; Pint PASS 1708 files; VP 923 formatted, 453 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. Initial source check failed only Node test unawaited promises; await registration fixed it. SSR/TS and fresh PG passed.

## Screenshots

Prior actual synthetic role navigation audit 246 destinations across owner/operations/member/client, and current actual EN 1440/FR 390 Finance and Delivery transitions preserving the entity. Complete 1180 and state-by-state screenshot matrix remains for the release gate.

## Self-review against the guide

No new styling or duplicate links; protected route and sidebar visibility now use the same existing capabilities. No access grant or authorization bypass.

## Data

No migrations, seed changes, real data, or production actions. Synthetic only.

## Speed

No new database query: capability derived from the preexisting permission codes; nav groups filtered locally.

## Questions and gaps

Final report-only hosted check and integrated release acceptance remain pending.
