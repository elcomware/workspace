## What I did

Added a manager-only, transient statement comparison for one legal entity, bank account and
inclusive date range. The operator supplies the signed opening and closing statement balances.
The application does not post, store, approve or mark a reconciliation complete.

- `Modules/Finance/app/Services/BankStatementComparison.php` uses one SQL snapshot over all
  selected imported lines and the scoped account’s posted ledger history. It shows gross and net
  movements, arithmetic closing, unexplained difference and opening/closing/movement gaps
  where the ledger is safe to compare. Current valid matches, unmatched, legacy, reversed and
  invalid/review cases are separate; a later reversal is recognized as current status.
- `Modules/Finance/app/Http/Controllers/BankStatementComparisonController.php` and the
  single bank comparison POST in Finance routes use verified/active tenant manager scope,
  CSRF, signed amount validation and private no-store JSON; no balance input in the URL or
  flashed validation input. No finance or audit writes.
- `BankingData.php`, `BankingSection.tsx`, `BankStatementComparison.tsx` and its scoped stylesheet
  provide the signed form and read-only results in English and French.
- Banking-only hunks in `FinanceSection.php` and finance `index.tsx` preserve the manager form
  under the existing currency guard. That path exposes only authorized bank choices, not combined
  balances, transactions or unavailable book figures.

## Checks

| Check                                      | Command or evidence                                                                                                                              | Real final output                                                                                                                                   |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Focused SQLite + bank/currency regressions | `php artisan test --compact Modules/Finance/tests/Feature/{BankStatementComparisonTest,ReportCurrencyIntegrityTest,BankStatementImportTest}.php` | `{"tool":"pest","result":"passed","tests":11,"passed":7,"assertions":343,"duration_ms":4684,"skipped":4}`                                           |
| Focused actual PostgreSQL 17               | Same suite against `bank_comparison_synthetic`                                                                                                   | `{"tool":"pest","result":"passed","tests":11,"passed":10,"assertions":396,"duration_ms":9163,"skipped":1}`                                          |
| PostgreSQL indexes                         | `php artisan db:index-audit`                                                                                                                     | `Missing foreign-key indexes: 0`                                                                                                                    |
| Scoped backend                             | Pint test + PHPStan on comparison PHP paths                                                                                                      | `{"tool":"pint","result":"passed"}`; `{"tool":"phpstan","result":"passed","errors":0}`                                                              |
| TSX/CSS and TypeScript                     | VP on three files; CSS token audit; `tsc --noEmit --incremental false`                                                                           | `pass: Found no warnings or lint errors in 2 files`; `TOTAL {} dry run`; TypeScript exit 0                                                          |
| Exact rebuilt Chromium                     | `finance-CwhdUFUf.js`; isolated PostgreSQL, EN 1440, FR dark 390                                                                                 | Both previews included 208 selected importer-created rows, exact signed equation, current reversal, private/no-store POST and unchanged Banking URL |
| Actual unsafe ledger                       | EN 1440, after synthetic historical currency mismatch                                                                                            | Aggregate banking balances stayed suppressed; signed comparison returned the same statement arithmetic plus typed ledger unavailability             |
| Broad checks                               | Hosted whole-repository and owner DB release gates                                                                                               | Not run by this lane                                                                                                                                |

Precision checks use a real PostgreSQL DECIMAL(20,4) near the storage limit:
`9999999999999999.9999` inflow less `0.0002` outflow gives `9999999999999999.9997` net
and an exact `0.0002` difference. SQLite does not advertise calculation and cannot return
statement or ledger results even for an authorized manager. The database-specific skips
are intentional.

The sample net movement was `31.5105` XOF from 208 selected rows, computed closing
`131.5105`, and unexplained statement difference `0.4895`. The safe closing gap was
`16.8865`. The currency-unsafe version kept statement figures and returned no posted balances.
Tests also exercise cross-tenant and wrong-entity refusal, shared bank-to-ledger mappings,
negative values, date cutoff and no flash/write behavior.

## Screenshots

Visually inspected synthetic captures `comparison-1440-en.png`,
`comparison-390-fr-dark.png`, `comparison-blocked-ledger-1440-en.png` and
`comparison-sqlite-unavailable-390-fr.png` in the statement
comparison evidence folder. The phone uses localized decimal commas and is scrolled to the
result after submission; no horizontal overflow or renderer errors.

## Self-review against the guide

Uses the shared Panel, controls, HelpTip and ledger link; no duplicate navigation. Dates and
statement balances start blank. The arithmetic cannot be mistaken for an approval; unsafe
ledger comparisons have an explanation instead of a false zero or mixed currency.

## Data

No migration, seeder, owner database, posting, saved comparison or approval added. Synthetic
imports and journal fixtures used isolated PostgreSQL. SQLite tested explicit HTTP and browser
refusal while preserving existing import. The preview
does not write raw balance values or a reconciliation state.

## Speed

No new caches, indexes, queues or writes. The bank scope and all preview totals are read from
one CTE snapshot, with existing tenant bank/ledger indexes and at most five summary rows.
The register’s 200-row default display is not an arithmetic limit.

## Questions and gaps

A zero statement equation does not prove completeness or close reconciliation. Statement opening
and closing amounts are operator-supplied, not read from a bank feed. Separate append-only
reconciliation evidence, review and approval are not in this slice. Host request tracing must
not capture sensitive comparison bodies.
