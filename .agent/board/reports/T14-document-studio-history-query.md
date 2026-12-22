# T14 · Query only the six Studio revisions users can see

## What I did

`Modules/Documents/app/Services/DocumentsDashboardData.php` now asks the database for
the six newest revisions **per visible document**, instead of hydrating all versions and
slicing in PHP. The Studio already showed those same six. Approval status still uses each
latest revision, and the total count still counts every revision. Older saved revisions remain
stored and available to authorized consumers through the existing Document Library contract.

`Modules/Documents/tests/Feature/DocumentStudioHistoryLimitTest.php` checks exact revision
order and wording across two documents, one eager read, the number of hydrated models,
unchanged historical counts, and same-/cross-tenant historical lookup.

## Checks

| Check                        | Command or evidence                                               | Real output                                                                                                                                                                                                                                        |
| ---------------------------- | ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Red regression               | Scoped feature test against original eager load                   | `Failed asserting that 38 is identical to 12.` The original code already displayed the correct six; it over-fetched.                                                                                                                               |
| SQLite                       | `pest` on Studio History Limit, Handoff and Stationery tests      | 5 passed, 220 assertions, 2321 ms                                                                                                                                                                                                                  |
| PostgreSQL                   | Same tests in a fresh disposable database                         | 5 passed, 220 assertions, 3017 ms                                                                                                                                                                                                                  |
| Static PHP                   | Scoped PHPStan/Pint on the service and test                       | PHPStan 0 errors; Pint passed                                                                                                                                                                                                                      |
| Whitespace                   | `git diff --check -- <changed paths>`                             | Exit 0                                                                                                                                                                                                                                             |
| Actual Chromium + PostgreSQL | `bash workspace-resume-evidence/run-document-history-limit-qa.sh` | Versions 30–25 shown; loading v25 restored exact text; Back/Forward kept the unsaved restored text after a fresh scope check; save used base v30 and created v31; reload reopened the same text, with versions 31–26. Zero browser errors; exit 0. |

## Screenshots

`workspace-resume-evidence/document-history-limit-verify/document-six-version-window-1440.png`
shows the actual six-item history window and current revision. Inspected in Chromium.

## Self-review against the guide

No layout, label, formatting, saved-content, Word/print or guard changes. The separate Document
Library historical lookup is untouched. This is a database query bound, not a new history policy.

## Data

No migrations or seeder changes, no owner database used. Fresh disposable PostgreSQL fixtures
used 20 additional documents with 30 distinct synthetic versions each.

## Speed

| Measurement on the same-shaped PostgreSQL fixture |  Before |   After |
| ------------------------------------------------- | ------: | ------: |
| Visible documents                                 |      21 |      21 |
| Revision models hydrated by the whole service     |     601 |     121 |
| Revision models returned to the Studio            |     121 |     121 |
| Service SQL queries                               |      43 |      43 |
| Uncompressed `records` JSON bytes                 | 134,750 | 134,750 |
| Uncompressed Studio service payload bytes         | 141,724 | 141,724 |

The database partitions the eager revision query by document and returns only the top six,
reducing hydration by 480 models (79.9%) in the fixture. Comparison also confirmed identical
recent revision lists. These numbers measure rows/bytes, not a claimed production latency
improvement. The separate repeated same-project media resolution is not changed here.

## Questions and gaps

No attempt to reduce actual response size or change which historical versions the Studio shows.
The measurement supports a follow-up on repeated media-space lookups, independent of this change.
