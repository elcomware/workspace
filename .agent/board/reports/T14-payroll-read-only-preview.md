# T14 · Payroll dashboard stays read-only

## What I did

The dashboard reads a configured BASE component if one exists. An organization without one still sees its contractual base and calculated preview, without a GET creating payroll configuration. Preparing a draft voucher retains the existing explicit BASE creation and persisted line.

## Checks

- Regression initially failed: opening Payroll created a BASE row.
- PostgreSQL and SQLite: four tests, 180 assertions each. The real HTTP GET twice leaves BASE, pay runs and payslips absent. An explicit synthetic draft voucher then creates one BASE and stores the exact 1000.0000 line/net. A later GET preserves that row.
- Existing configured BASE semantics and amounts retained; foreign and ordinary user scopes remain protected.
- Scoped Pint and PHPStan pass. Query budget remains 11/11/11 at 3/23/103 synthetic contracts.

## Data and self-review

No production or external records, no release of payments, no migration or dependencies. The existing draft voucher action remains unchanged. All cases used isolated fixtures and database rollback.
