## What I did

Replaced a tenant action that globally marked country rules verified with an append-only, entity-scoped record of an internal review. This is recorded evidence, not a legal opinion, authorization to issue invoices, or statutory approval.

- `Modules/Jurisdictions/app/Http/Controllers/JurisdictionController.php` and `app/Actions/RecordJurisdictionReview.php`: require the actual active authenticated access manager, matching current entity/country pack, documented source reference and ordered interval. Re-authorize the fresh account and locked active membership after taking the entity lock. Store the evidence and minimal audit in a transaction. Reject foreign IDs and frameworks, and do not update the global registry.
- `Modules/Jurisdictions/app/Models/JurisdictionReview.php` and its additive migration: tenant-scoped review, composite entity/actor foreign keys, effective interval and immutable observation fields. No mutation or deletion route.
- `Modules/Jurisdictions/app/Services/JurisdictionReferenceVersion.php`: app reference identifier computed from observed inherited reference contents, not an official edition or authenticity check.
- `Modules/Jurisdictions/app/Services/Contracts/DatabaseJurisdictionPacks.php` and `app/Models/JurisdictionPack.php`: old globally verified flags and cached flags no longer confer readiness or display a verifier. Old registry/audit rows remain intact.
- `Modules/Access/app/Services/ControlsEvidence.php`: report only the new scoped review action as historical evidence, without source citations or reviewer details.
- Jurisdiction and Access feature tests exercise role, tenant/entity isolation, old records/cache, recorded source, inclusive dates, and reference drift.

## Checks

| Check                                                | Command                                                                 | Real final output line                                                                         |
| ---------------------------------------------------- | ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| SQLite jurisdiction and controls suites              | `bash /workspace/shared/jurisdiction-review-proof/run.sh`, SQLite stage | `{"tool":"pest","result":"passed","tests":15,"passed":15,"assertions":315,"duration_ms":8518}` |
| PostgreSQL 17 typed jurisdiction and controls suites | Same script, PostgreSQL stage                                           | `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":217,"duration_ms":3865}`   |
| Scratch foreign-key index audit                      | `php artisan db:index-audit`, same PostgreSQL database                  | `Missing foreign-key indexes: 0`                                                               |
| PHPStan (all scoped paths including tests/migration) | `vendor/bin/phpstan analyse --no-progress <scoped paths>`               | `{"tool":"phpstan","result":"passed","errors":0}`                                              |
| Pint (all scoped paths)                              | `vendor/bin/pint --test <scoped paths>`                                 | `{"tool":"pint","result":"passed"}`                                                            |
| Other full project checks, browser and build         | Deferred to integration; no frontend was changed in this slice          | No whole-app pass claimed.                                                                     |

## Screenshots

None for backend-only work. The old verification form must be swapped alongside this backend, not shipped separately.

## Self-review against the guide

No invented local laws, rates, tax requirements, dates or professional qualifications. Sources are private to the selected workspace and never duplicated into the audit payload. The status “current” is solely the recorded interval date comparison and is not a readiness designation. A changed reference is displayed separately. The review neither performs independent verification nor applies tax/payroll/invoice policy.

## Data

One additive migration, `Modules/Jurisdictions/database/migrations/2026_12_26_000212_create_jurisdiction_reviews.php`. No changes to existing reference values, seeder input or old verification history. All migrations were exercised only on disposable SQLite/PostgreSQL synthetic databases; no owner database actions.

## Speed

One entity-scoped indexed read for the latest record; the source fingerprint is evaluated only when displaying an existing record or recording new evidence. The fixed read-only reference catalogue now resolves pack ancestry in one read, and kept the existing under-30-query screen test passing. Indexes support scoped latest review, actor foreign key, and pack. No queues; no tenant evidence cache or global cache invalidation on writes.

## Questions and gaps

Pending integrated bilingual UI and browser acceptance. This slice does not introduce independent adviser approval, statement of statutory compliance, links to private documents, invoice/payroll enforcement, reference source certification, or edit/delete/revocation workflows. “Latest” means latest recorded review, not a claim of coverage or a search for the presently applicable regulation.
