# T05a — Exact manual cash planning scenario

## What I did

Added a read-only, entity-scoped cash scenario using the strict posted cash bridge as the opening basis on the current cutoff. Operators enter positive decimal-string amounts, directions, dates and optional notes; a 90-day horizon and up to 100 assumptions are bounded. Each projected day uses exact four-decimal money arithmetic and shows closing, lowest day-end, and first negative date. No assumptions or books are persisted, and receivables/payables are explicitly not included automatically. The report shell does not prepare books or load a legacy billing snapshot.

## Checks

- Red: missing calculator and POST route; new tests then passed.
- SQLite: 20 passed, 137 assertions, one exact PostgreSQL-only test skipped.
- PostgreSQL 17: 21 passed, 153 assertions, including exact cash basis and current cutoff, no future postings, precision, scope, invalid input, untouched books and read-only shell.
- Actual authenticated PostgreSQL browser, EN light 1440 and FR dark 390: 100.1234 opening minus 150.0001 manual payment gives -49.8767. French decimal comma accepted. No automatic POST; one explicit request, invalid edit cleared prior result and did not send another. Empty books show no amounts. No browser error or horizontal overflow.
- Scoped PHPStan, Pint, TypeScript and Vite production build passed. Independently reviewed service, routes, UI, exact decimal, scope and stale result protection; localized amount help accessible name.

## Screenshots

Real authenticated synthetic-data browser, EN desktop and FR dark phone. Visually reviewed and tightened form spacing, moved amount explanation into a help tip. No production financial data or writes.

## Self-review against guide

No false source coverage, no inferred obligations, no statutory forecast claim, no future financial posting. Receivables due has a separate direct link. Manual assumptions are ephemeral and result invalidates on edits, entity, date or currency change.

## Data and speed

One exact posted basis query via CashBridge, no load/write until explicit calculation; at most 90 output days and 100 inputs, no loop queries or floats. The shell test verifies no ledger or billing content query.

## Questions and gaps

Actual recorded commitment sources, including reliable supplier schedules and explicit collection/payment assumptions, remain separate tasks. The scenario is not a full cash forecast or a bank statement.
