# T05a · Manual normalized bank statement preview and import

Authorized managers can select an actual bank account belonging to the active legal entity, download the normalized four-column CSV template (booked_on, reference, amount, currency), and preview the same selected file without creating records. Preview reports new rows, duplicates, conflicts and line-specific errors. Input is bounded to 1 MiB / 1,000 rows. Dates and signed scale-four decimal amounts are validated, future booked dates and currency mismatches rejected, and references remain opaque. No vendor format, FX or statutory banking assumption is made.

Explicit confirmation requires the same immutable file and short-lived scoped receipt; the server reauthorizes the manager and locks the selected bank account, reclassifies the records, inserts only new rows and rejects the entire conflict batch. A repeat skips exact duplicates and never overwrites an existing reference or journal link. Audit records counts without raw file details. No automatic journal entries or reconciliation are created. The register honestly labels imported, unreconciled and linked records; the source file is not retained.

## Verified

Actual dedicated disposable PostgreSQL 17 tests: four passed, 127 assertions, covering exact large decimal, duplicate/linked reference preservation, conflict and transaction scope/authorization/receipt/date/currency, no journals posted. Broad isolated SQLite Finance 43 passed, 497 assertions, one separate explicit PG-only P&L precision skip; scoped PHPStan and Pint passed. The current backend is additive with no database schema migration.

Actual isolated PostgreSQL/Chromium: downloaded exact header template, invalid header rejected, preview then cancelled with no rows persisted, explicit confirmation inserted precisely two synthetic rows (one exact duplicate), signed fractional amount remained unreconciled, duplicate-only and changed-reference conflict both prevented confirmation. French dark phone at 390/320 had no document overflow or JavaScript errors; visual review prompted compact spacing and localized keyboard-accessible file selection. Final whole workflow rerun passed including keyboard focus, translated label and selected filename. Combined client/SSR build and TypeScript, scoped formatting/lint/token checks passed. No production statement, actual bank transaction, customer data, external upload or email.

Real bank-specific feed formats, authorizing a journal match/unmatch, reconciliation closing, forecast and deployment remain separate.

## Hosted static-test correction

The first hosted PHPStan run rejected dynamic Pest test call types. Converted the four regression cases to explicit typed PHPUnit methods and fixture helpers, preserving assertions and production source. Scoped PHPStan including the test and Pint passed. Both isolated SQLite and a fresh dedicated PostgreSQL 17 ran all four tests with 127 assertions successfully; the PostgreSQL exact large decimal case remained covered. No suppression, workflow or import logic change.
