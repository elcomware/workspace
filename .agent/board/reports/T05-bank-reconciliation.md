# T05 — Recorded bank reconciliation evidence

## Delivered
Records complete statement evidence only after explicitly confirmed, exact matched statement/posted ledger, no gaps, no reversals/unmatched rows, no overlap, and continuity from previous closing balance where applicable. Scoped to the same legal entity, bank and manager. Encrypted preview receipt carries bounded expiry and exact evidence fingerprint from single PostgreSQL statement snapshot; rechecks actor and evidence after bank lock. Append-only record and audit, no edits to transactions, matches, journals, or balances. Latest 20 record summaries, not a live re-evaluation. No SQLite reconciliation authority.

## Checks
- Mixed recovered T05/T09 tree PostgreSQL scoped: 7 tests, 6 passed, 193 assertions, 1 skipped. SQLite scoped: 2 passed, 122 assertions, 5 PG-only skipped. PHPStan scoped zero; npm types and SSR build succeeded. Exact hosted checks pending.
- Actual Chromium synthetic statement: matched bank, complete source, confirmation disabled until complete declaration, preview, record, history, French mobile switch; no JS errors/overflow. Final `PASS actual fully matched synthetic statement preview, recorded, immutable history, EN/FR no JS/overflow`, database row count 1. EN1440 and FR390 screenshots retained separately.

## Remaining verification
Independent exact review, PostgreSQL competing confirmation and permission-revocation during lock race, full CI, no production data or live rates. This is one reconciliation evidence workflow, not an end-to-end bank import or accounting close.
