## What I did

Added configurable payroll-estimate setup isolated from employment contracts, pay runs, vouchers and the ledger. The purpose is to test configuration with fictional inputs before production verification work exists.

- `Modules/Payroll/app/Http/Controllers/DraftPayrollEstimateController.php`, the four private route additions, `app/Services/DraftPayrollEstimates.php` and two additive models: record an explicit preview-only employer assertion and immutable effective-dated parameter versions; preview one selected parameter against a persisted contract base, with no payroll rows written.
- `app/Contracts/People/{EmploymentTerm,EmploymentTerms,NullEmploymentTerms}.php` and `Modules/People/app/Services/Contracts/ContractEmploymentTerms.php`: add an exact persisted base accessor while preserving existing float consumers, and give setup lists minimal salary-free contract selectors.
- `Modules/Payroll/database/migrations/2026_12_26_000214_create_payroll_estimate_settings.php`: two tenant-scoped additive tables with existing employer-entity, actual actor and employment-contract foreign keys. No change to the employment, PayRule, voucher or payment tables.
- `Modules/Payroll/tests/Feature/DraftPayrollEstimateTest.php`: active configuration, role and entity isolation, legacy unassigned terms, effective and same-day corrections, explicit zero, production conditions, historical integrity and exact large PostgreSQL amounts.

## Checks

| Check                                             | Command                                                                                                                | Real final output line                                                                                     |
| ------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| SQLite new and all existing People workflow tests | `bash /workspace/shared/draft-payroll-estimate-proof/run.sh`, SQLite stage                                             | `{"tool":"pest","result":"passed","tests":16,"passed":15,"assertions":526,"duration_ms":3960,"skipped":1}` |
| PostgreSQL 17 targeted T07a                       | Same script, PostgreSQL stage                                                                                          | `{"tool":"pest","result":"passed","tests":3,"passed":3,"assertions":132,"duration_ms":3619}`               |
| PostgreSQL 17 T06a boundary regression            | Same script, separate targeted suite                                                                                   | `{"tool":"pest","result":"passed","tests":4,"passed":4,"assertions":128,"duration_ms":4169}`               |
| Scratch foreign-key indexes                       | Same script, ephemeral PostgreSQL `php artisan db:index-audit`                                                         | `Missing foreign-key indexes: 0`                                                                           |
| Scoped PHPStan and Pint                           | `vendor/bin/phpstan analyse --no-progress` and `vendor/bin/pint --test` against all exact backend/migration/test paths | `{"tool":"phpstan","result":"passed","errors":0}` and `{"tool":"pint","result":"passed"}`                  |
| Architecture                                      | `php scripts/agent/xmod.php`                                                                                           | `0 refs`                                                                                                   |
| Full project and frontend checks                  | UI integration separate                                                                                                | No full repo, hosted or browser pass claimed from this backend-only slice.                                 |

## Screenshots

None. Separate UI work adds the draft-estimates context without changing official payroll surfaces.

## Self-review against the guide

Employer identity is never inferred by currency or by default primary entity. Org-wide access managers alone may record an explicit preview assertion; payroll managers may record unverified parameter versions and use development previews. Current versions use explicit effective dates and the newest precedence, without reviving expired earlier settings. Configuration distinguishes missing values from an intentional zero. The only two methods are fixed amount and percentage of the actual contract base. No arbitrary code, proration, FX, overtime, tax tariff, statutory thresholds, net calculation, mandated rounding, automated activation or payment. Exact results with more than four fractional places are withheld rather than rounded silently. The preview produces no persistent salary calculation or new audit event.

## Data

New additive migration only. No historical run, voucher, payment, employee contract or legacy rule backfill. No default synthetic or real rates added by seeder. Schema and endpoints exercised only against fictional data in transient SQLite and PostgreSQL 17. A development-capable runtime and matching development-capable configuration are both necessary before displaying synthetic settings or estimating. Unverified planning records in production do not activate any calculation.

## Speed

Latest employer and parameter observations are ranked by indexed tenant/scope/effective date in SQL. Only latest observations are hydrated for current selection; settings history is bounded to 100 versions. No contract salary columns loaded for setup choices; a single approved contract base is loaded for one authorized development estimate. No queue, cache or external calls.

## Questions and gaps

Production calculations require an independently reviewed effective-dated configuration with accepted evidence, real contractual employer assignments, authorized statutory methods/rounding and an approved posting process. None are inferred here. An estimate is one parameter amount over one stated contract base and its frequency, not a paycheck. Existing legacy payroll remains separate and unchanged by these endpoints.
