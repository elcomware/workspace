# T04 — Posted cash bridge engine

## What I did

Added a read-only PostgreSQL opening-to-closing reconciliation for one entity, one date range and its currently identified cash accounts. Opening, closing, gross movements and internal/unclassified buckets derive from the same statement snapshot. Only a valid two-line, two-account pure cash transfer is marked internal. Everything else is unclassified, not guessed operating/investing/financing cash.

## Checks

- Red: missing bridge service; SQLite now returns an explicit unsupported result, with three PostgreSQL-only cases skipped.
- PostgreSQL 17: six tests, 92 assertions passed (synthetic data).
- Checks exact rounding and large signed amounts, one-statement snapshot, day boundaries, entity isolation, no identified cash, invalid/duplicate/FX mappings and malformed or cross-entity journal legs.
- Scoped PHPStan zero errors and Pint passed.
- Independent SQL-only synthetic check: 100,000 posted journals / 200,000 lines, planning 2.083ms, execution 926.356ms, temp read 8775 and written 7944 blocks. This is not whole page performance and temp spill requires follow-up.
- Hosted CI: pending.

## Screenshots

No route or UI exposed in this internal backend slice.

## Self-review against guide

No bank confirmation, account-completeness or statutory statement claimed. Read-only, no postings, rates, payment, actual finance data or guessed classifications. All amounts withheld on inconsistent mapping, mixed currency, malformed journal or reconciliation defect.

## Data and speed

No new schema; existing entity/date and ledger-line indexes. Single PostgreSQL statement, exact decimal amounts. Full history through selected date is needed to detect defects, so large-ledger performance still needs measured optimization.

## Questions and gaps

Historical cash classification/versioned rules, reviewed category assignments, report UI and exports, forecast, query profiling and production verification remain separate. No actual bank reconciliation or statutory reporting claim.
