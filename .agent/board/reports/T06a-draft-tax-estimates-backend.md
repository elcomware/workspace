## What I did

Added editable, effective-dated estimate settings by legal entity and a development-only estimate for a saved invoice draft. Estimates are deliberately separate from the actual invoice lines, issue, payment and ledger flows. No tax rates, deadlines or legal treatment were assumed.

- `Modules/Finance/app/Http/Controllers/DraftInvoiceTaxEstimateController.php` and exact Finance route additions: private, no-store manager APIs for policy versioning and fixed-decimal draft snapshots. Existing invoice screens and official workflows are unaffected by these backend endpoints.
- `Modules/Finance/app/Services/DraftInvoiceTaxEstimates.php`: explicitly choose an assessment date and treatment, select the latest effective version under the legal entity lock, forbid fallback to an expired version, retain older snapshots and detect staleness if the draft or policy changes. An unset treatment is not a zero rate. Development estimates are not a statutory rounding or issuance policy.
- `Modules/Finance/app/Models/{InvoiceTaxPolicyVersion,InvoiceTaxEstimate}.php` and additive migration: store bounded source/provenance and actual actor, dates, exact decimal results and an immutable draft estimate. No policy or estimate update/deletion endpoint.
- `Modules/Finance/tests/Feature/DraftInvoiceTaxEstimateTest.php`: real scoped settings/draft APIs, effective and same-day correction behavior, production synthetic exclusion, absence versus intentional zero, stale draft/history checks, exact large PostgreSQL numeric and existing issue isolation.

## Checks

| Check                                                                   | Command                                                                               | Real final output line                                                                                       |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Full Finance tests on SQLite                                            | `bash /workspace/shared/draft-tax-estimate-proof/run.sh`, SQLite stage                | `{"tool":"pest","result":"passed","tests":71,"passed":68,"assertions":1104,"duration_ms":40323,"skipped":3}` |
| PostgreSQL 17 targeted, after fail-closed environment consistency check | Same test in the synthetic PostgreSQL harness                                         | `{"tool":"pest","result":"passed","tests":4,"passed":4,"assertions":128,"duration_ms":4492}`                 |
| SQLite focused, after environment consistency check                     | `vendor/bin/pest Modules/Finance/tests/Feature/DraftInvoiceTaxEstimateTest.php`       | `{"tool":"pest","result":"passed","tests":4,"passed":3,"assertions":122,"duration_ms":2951,"skipped":1}`     |
| Scratch foreign-key index audit                                         | Same script, scratch `php artisan db:index-audit`                                     | `Missing foreign-key indexes: 0`                                                                             |
| Scoped PHPStan                                                          | `vendor/bin/phpstan analyse --no-progress <backend, migration, route and exact test>` | `{"tool":"phpstan","result":"passed","errors":0}`                                                            |
| Scoped Pint                                                             | `vendor/bin/pint --test <backend, migration, route and exact test>`                   | `{"tool":"pint","result":"passed"}`                                                                          |
| Full app, frontend and browser                                          | Frontend integration is separate                                                      | No full repo, release or browser pass claimed for this backend slice.                                        |

## Screenshots

None for backend-only work. The UI counterpart is the Finance → Invoices tax-estimate settings and a saved-draft private estimation panel.

## Self-review against the guide

No actual VAT amount was presumed. Only a user-selected treatment and explicitly configured effective-dated input may drive a synthetic or unverified development estimate. Configuration, review evidence and legal approval are separate. The payment, official invoice line, reference, actual books and statutory filing flows do not read these estimates. No implicit application of potentially outdated global packs. Production does not return synthetic settings or estimates and has no verification/promotion bypass. Both runtime and configured environment must explicitly permit development use.

## Data

One additive migration, `2026_12_26_000213_create_draft_invoice_tax_estimates.php`; no historical backfill, seeder or owner data changes. SQLite and disposable PostgreSQL 17 ran only fictional inputs. Production-behavior tests used the synthetic in-memory app with production environment guard and actual test CSRF; no deployed configuration was read or altered.

## Speed

Bounded settings history and four indexed treatment lookups. One tenant/entity invoice query with requested draft rows, one snapshot and one current policy lookup for estimate preview. Effective/version and foreign-key/index audit passed. No jobs, caches, trackers or external requests.

## Questions and gaps

The calculation is explicitly a fixed-four-decimal internal estimate; statutory basis, per-line rounding, thresholds, exemptions, source verification and independent approval are not implemented. For production use, real owner/adviser-entered evidence and independent scoped approval must be designed separately before any path calculates, posts, issues or files. Payroll rules and employer legal-entity linkage are separate. The existing official invoice flow is intentionally unchanged.
