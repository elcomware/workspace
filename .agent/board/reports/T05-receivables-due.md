## What I did

Added a Banking link to a separate, read-only Receivables due register. It shows a selected active legal entity’s issued obligations by recorded due date, with overdue separate from due today or later. The view does not predict collection dates or combine commitments with posted cash.

## Checks

- Test-first 404 confirmed the GET did not exist. Synthetic PostgreSQL (2 tests, 90 assertions) and SQLite (1 test, 31 assertions, 1 PostgreSQL-only skip) cover explicit entity selection, oversized IDs, unauthorized and foreign scopes, archived entities and no chart/period provisioning. PostgreSQL also verifies exact near-limit amounts, inclusive due date, future issues/receipts, missing evidence and reversed receipts. SQLite never supplies exact monetary amounts.
- Scoped Pint/PHPStan, TypeScript, client and SSR builds passed.
- Chromium: Banking link and correct return, due and overdue views, unavailable amounts and no Finance writes. Evidence provided separately.
- Review correction: the help button has a localized accessible name and the unsupported-amount notice uses user-facing wording without naming a database engine.

## Screenshots

Receivables due English desktop and French phone under the supplied browser evidence.

## Self-review against the guide

The route applies Finance read authorization separately from link visibility and does not call the preparatory Finance index action. The indexed invoice page and evidence use a single PostgreSQL statement. An exact outstanding amount requires matching frozen invoice/application, entity/currency/date-scoped posted receivable evidence, and unreversed properly scoped allocations. Unsupported or inconsistent evidence remains unavailable, not zero.

## Data

No database schema, ledger or workflow writes. No rates, currency conversion, banking balance or payment dates inferred. Only synthetic test records used.

## Speed

Bounded 25-row pages; evidence is resolved only for the selected page and no running totals are calculated.

## Questions and gaps

A combined forecast is not supported: purchase orders do not establish legal entity, payable due date or remaining settlement balance; payroll estimates are not scheduled cash disbursements. No payables, forecast line, historical claim or aggregate is shown. The register uses civil due dates rather than excluding obligations at an accounting-year boundary.
