# T02 — Numbering availability and honest previews

## What I did

Separated the thirteen record types with an automatic allocator consumer from five unconnected types (supplier, credit note, supplier bill, expense claim, fixed asset). Planned rows retain their saved pattern, show a concise read-only status with help tip, and have no next-number forecasts or save/restore actions. Crafted manager writes return 422 before invoking the write actions, including legal-entity overrides.

## Checks

- Red: expected exactly five planned rows, got none.
- SQLite: 8 tests, 99 assertions passed, including twenty rejected manager writes and identical scheme, counter and audit snapshots.
- PostgreSQL 17: 8 tests, 99 assertions passed.
- Scoped PHPStan: zero errors after correcting the test's collection type and using the real Vite build; scoped Pint passed.
- TypeScript and actual Vite production build passed.
- Hosted CI: initial run reported test-only PHPStan issues, corrected without changing workflows or locks; final run pending.

## Screenshots

Actual Chromium browser authenticated using two isolated synthetic managers. English light at 1440px and French dark at 390px: the planned supplier editor has no editable fields or form; the connected client editor still has inputs. Both have no horizontal overflow or browser errors. Visually inspected the two screenshots; reused the shared Panel header for the planned detail.

## Self-review against guide

Independent source review passed. Existing authorization, patterns and allocation rules remain. No real numbering, finance posting, data backfill, or production configuration changes.

## Data and speed

No schema change or added query, existing screen query-budget test passed. Historical counters and configurations preserved. Existing GET default-seeding behavior is unchanged.

## Questions and gaps

Five allocation paths remain unimplemented; this slice does not claim their automatic numbering works. Existing per-entity allocation wiring also requires separate coverage and explicit domain decisions. The original T02 task is not represented as fully complete by this status correction.
