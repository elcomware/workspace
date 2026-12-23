# T04 — Posted cash balance bridge report

## What I did

Added a permission-scoped read-only cash balance bridge to the existing Finance Reports workspace. The shell does not provision chart/period records or query the heavy ledger or legacy billing data. The report fetches asynchronously for one selected entity and strict date range, discards stale requests, and presents exact four-decimal opening, closing, gross/net and neutral internal/unclassified movements. Current identified accounts are labelled; statutory, bank reconciliation and forecast claims are avoided. The existing posted cash movements report is unchanged.

## Checks

- Red: the new report view fell back to income; the missing JSON route did not enforce the expected permission behavior.
- SQLite: two tests, 113 assertions passed, one PostgreSQL-only exact arithmetic test skipped.
- PostgreSQL 17: three tests, 138 assertions passed; exact balances and groups, permission and cross-entity enforcement, malformed dates, withholding amounts on inconsistent mapping, identical before/after finance tables, no ledger or billing in shell.
- Actual authenticated Chromium on a real isolated PostgreSQL synthetic fixture: EN1440 light and FR390 dark, exact closing 110.1245/110,1245, no overflow or browser errors. Inspected screenshots, tightened toolbar to 139px desktop and retested.
- Scoped PHPStan, Pint, TypeScript and actual production build passed.
- Hosted CI pending.

## Screenshots

Two actual browser screenshots reviewed, only synthetic entries. The report remains read-only; no exported statutory label.

## Self-review against guide

No rate or category guessing, no actual financial transaction. Existing finance permission, entity selection, localised dates and exact decimal formatting. Error or unavailable state does not expose stale amounts.

## Data and speed

No new schema. The shell does not block on journal calculations. Asynchronous JSON query uses the existing one-snapshot bridge; a separate request throttle bounds per-user demand. This is not a background job; 100,000-entry prior SQL-only rehearsal was approximately 0.93s with temp spill. Further staging scale/timeout profiling remains open.

## Questions and gaps

Reviewed category rules/assignments, forecast, report-wide performance and staging acceptance remain separate.
