## What I did

Added review evidence for exactly one tax or payroll configuration version at a time. This uses the existing Access approval request and assigned-step workflow, requires a fresh, independent organization-wide access manager, and never activates estimates, issuance, payroll or posting.

- `app/Contracts/Access/{Approvals,NullApprovals,ConfigurationApproval}.php`, Access `CreateApprovalRequest`, `DecideApprovalStep`, `ApprovalDirectory`, `ApprovalRequest` and Access dashboard DTO: protected purpose and bound fingerprint; existing parallel/terminal behavior and unrelated-approval privacy remain unchanged. The generic decision route rejects protected requests, and its UI receives no eligible decision button for these requests.
- `app/Support/FinancialConfiguration{Kind,Version,Reviews}.php` and `app/Http/Controllers/FinancialConfigurationReviewController.php`: bind scoped exact version/current entity, configured numbers, assessment date, source edition, explicit basis and rounding parameters. Validate original fingerprint when deciding and require the same protected approval when reading state. Capture safe source observation without certifying authority or qualifications.
- Finance `InvoiceTaxConfigurationReviewController`, Payroll `PayrollParameterConfigurationReviewController` and contextual review GET/POST/decision routes: use only their own tenant/entity/version; no duplicate approval engine and no estimated or official monetary mutations.
- Access/Finance/Payroll each owns its additive migration. Protected Access request has no change to ordinary rows; module-specific links have composite tenant/entity/version FKs and a unique bound approval per version.
- `tests/Feature/Workspace/Governance/FinancialConfigurationReviewTest.php`: self/requester/author and wrong-role refusal, synthetic/tenant/entity/date/basis/rounding/source validation, generic route block, stale and mismatched link/read restrictions, real review state, audit and no issued or payroll changes.

## Checks

| Check                                                       | Command                                                                                                         | Real final output line                                                                                                                                                               |
| ----------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| SQLite new evidence plus terminal/approval privacy/Controls | `bash /workspace/shared/financial-configuration-review/run.sh`, SQLite stage                                    | `{"tool":"pest","result":"passed","tests":11,"passed":11,"assertions":316,"duration_ms":3774}`                                                                                       |
| PostgreSQL 17 same targeted suite                           | Same script, PostgreSQL stage                                                                                   | `{"tool":"pest","result":"passed","tests":11,"passed":11,"assertions":316,"duration_ms":4743}`                                                                                       |
| PostgreSQL protected reviewer role-revocation race          | Same script, separate app processes and actual lock wait                                                        | `Observed PostgreSQL request lock wait; org-wide review permission revoked while waiting; decision refused.` `Verified protected request and step still pending; no decision audit.` |
| PostgreSQL schema audit                                     | `php artisan db:index-audit` inside the same ephemeral database                                                 | `Missing foreign-key indexes: 0`                                                                                                                                                     |
| Scoped PHPStan / Pint                                       | `vendor/bin/phpstan analyse --no-progress <exact source/schema/test>` and `vendor/bin/pint --test <same paths>` | `{"tool":"phpstan","result":"passed","errors":0}` and `{"tool":"pint","result":"passed"}`                                                                                            |
| Architecture                                                | `php scripts/agent/xmod.php`                                                                                    | `0 refs`                                                                                                                                                                             |
| Full repository and browser                                 | Frontend/release integration separate                                                                           | No browser or full-repository pass claimed.                                                                                                                                          |

## Screenshots

None. The backend exposes the version-specific review context to a future UI. Existing Access approval action eligibility was checked with its real server-generated props. The contextual reviewer picker returns only minimal IDs/names for currently eligible independent organization reviewers and returns an empty list once requesting is unavailable.

## Self-review against the guide

An internal reviewer records review evidence, not legal certification or verified statutory compliance. Synthetic setup is ineligible. Independent actors, org and entity boundaries, source/version digest and server-checked assessment are explicit. The generic audit records activity, not policy values or source text. Protected read state does not accept an unrelated ordinary approval, even with a malformed legacy link. No statutory assumptions or secret source URLs are inserted.

## Data

Three additive migrations, no seeder/backfill, no mutation of prior estimate configuration versions, posted invoices or Payroll records. Fixtures and PostgreSQL workers used disposable databases and fictional settings. No real documents or rates were fetched, shared, or activated.

## Speed

Bounded indexed scope lookups, plus one scoped reviewer eligibility query while the form can be submitted; no queue or cache, no external reads. Review transactions lock the entity, linked contextual record and then existing request/step. Access rechecks active verified requester for protected writes and the current reviewer role after decision locks.

## Questions and gaps

UI integration, actual independent source verification, separately authorized production draft calculation, live invoice/payroll and filing remain future lanes. A protected approval is not activation. These endpoints do not check legal accreditation, infer salaries or rates, post an entry, update a contract or make a payment. Payroll employer-assertion verification is separate. Corrections after a review require a new immutable version.
