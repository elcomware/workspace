# P6b.4 · Explicit moderated questionnaire result publication

## What I did

Separate internal publication of the exact reviewed current moderation; explicit confirmation and reason, current moderation and prior publication CAS, existing cycle/target locks and locked positive global permission witness. A correction requires a newer moderation snapshot and never rewrites the prior released value or original submitted answers. Individual subjects and current direct managers/team or unit leads are frozen at first publication, and still must hold the relevant active verified relationship when reading; transfer, account remap or reviewer assignment alone cannot disclose the historic result. Group/organization results are not an employee nine-box. Optional nine-box is descriptive only, calculated from two exact axes against both explicit frozen policy thresholds, not rounded values or an automatic employment/pay decision.

- `QuestionnaireResultPublication` and additive migration: immutable revision chain, composite organization-and-target FK, hidden private rationale and audience identities, indexed subject/lead references.
- `PublishQuestionnaireResult` and `QuestionnairePublishedResult`: bounded current identity, reviewed snapshot and narrow read projection, no answer narratives, reviewer IDs, digests or reasons exposed.
- `QuestionnaireNineBox`: exact low/middle/high thresholds; missing/invalid/scored axis absent yields no classification.
- Cross-module `ReviewStaffDirectory` and `ReviewScopeDirectory` bounded one-employee or one-group lookups (People/Access implementations), avoiding an all-organization roster read on a private results page.
- Tests actual individual subject, lead, transferred manager and remapped account, collective team representative denied/lead allowed, revoked grant, concurrent publishing, immutable corrections and nine-box exact edges.

## Checks

| Check               | Command                                                                                                                                        | Real output                                                                                        |
| ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| Red                 | targeted Pest prior to classes                                                                                                                 | missing result action and nine-box class                                                           |
| SQLite              | `php vendor/bin/pest tests/Feature/Workspace/Strategy/QuestionnaireResultPublicationTest.php tests/Unit/Strategy/QuestionnaireNineBoxTest.php` | 6 passed, 164 assertions                                                                           |
| PostgreSQL 17       | same on disposable PG                                                                                                                          | 6 passed, 164 assertions                                                                           |
| Real PG concurrency | `php scripts/verify-questionnaire-result-publication-race.php`                                                                                 | two blocked publishers: one winner/one stale; grant revocation blocked correction, prior unchanged |
| Index audit         | disposable PostgreSQL                                                                                                                          | `Missing foreign-key indexes: 0`                                                                   |
| PHPStan             | whole repository                                                                                                                               | 0 errors                                                                                           |
| Pint                | scoped files                                                                                                                                   | passed                                                                                             |
| Module boundary     | `php scripts/agent/xmod.php`                                                                                                                   | `0 refs`                                                                                           |
| Full hosted CI      | exact PR                                                                                                                                       | pending                                                                                            |

## Screenshots

None: internal backend only, not yet connected to the staff or manager result-release UI. Existing moderation screen remains unreleased and does not pretend to publish. Browser gate follows the separate UI slice.

## Self-review against the guide

Strict manager and tenant scope, role recheck, narrow read, frozen launch-bound subject/lead audience, no generic audit text. Shared contract bounded reads avoid cross-module direct access. No result sharing beyond intended current actor, no data export or automated labour decision.

## Data

Additive result-publications and launch subject-account binding migrations. No backfill: legacy targets require exact immutable self evidence; otherwise subject access is withheld. The pre-first-publication account-remap regression was red before this fix; exact launch binding and legacy fallback now pass. Targeted migration 000034 rollback and reapply passed. No seed changes or existing data rewrite; synthetic SQLite/PostgreSQL only, including two independent real PG worker races. No real employee outcomes issued.

## Speed

Subject/lead lookups scoped by exact org and ID with bounded result; no roster-wide read in the new audience; indexes for composite history/audience. No queue or cache, final query budget remains release gate.

## Questions and gaps

Private HTTP and role-scoped release/acknowledgment UI, explicit accessible review of moderation before publication, group leads' own workbench, all viewport/theme acceptance and broader historical movement remain. Corporate employment/pay/dividend decisions remain human. No production readiness claim.
