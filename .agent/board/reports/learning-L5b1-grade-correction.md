## What I did

Added explicit, append-only grade corrections for released assessment results. The original attempt, score, wording and grading policy remain immutable. Only a current authorised manager can release a correction for another learner. The action locks the attempt and requires the expected latest revision, reason, re-scoring against the frozen rubric, and the existing tenant scope. The learner sees the newly released effective score and feedback, but not internal reasons. Staff see the original grade and correction history. A later credential must reference the exact evidence revision.

## Checks

| Check           | Command                                                                       | Real final output line                                                                                                        |
| --------------- | ----------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Full tests      | `vendor/bin/pest --parallel --processes=4`                                    | `{"tool":"pest","result":"passed","tests":1142,"passed":1018,"assertions":22645,"duration_ms":89118,"skipped":124}`           |
| TS              | `npx tsc --noEmit`                                                            | exit 0                                                                                                                        |
| PHPStan         | `vendor/bin/phpstan analyse --memory-limit=2G`                                | `{"tool":"phpstan","result":"passed","errors":0}`                                                                             |
| Pint            | `vendor/bin/pint --test`                                                      | `{"tool":"pint","result":"passed"}`                                                                                           |
| Frontend        | `npx vp check`                                                                | All 1434 files correctly formatted; no warnings or lint errors in 588 files (before this report; rechecked after formatting). |
| Module boundary | `php scripts/agent/xmod.php`                                                  | `0 refs`                                                                                                                      |
| Tokens          | No CSS changed in this slice                                                  | not applicable                                                                                                                |
| Media           | `php artisan media:doctor` (seeded scratch store)                             | `Media storage is healthy.`                                                                                                   |
| Upgrade         | `php artisan migrate --force` on previously seeded isolated PostgreSQL schema | `2026_12_25_190000_create_learning_grade_corrections .. 8.49ms DONE`                                                          |
| FK indexes      | `php artisan db:index-audit`                                                  | `Missing foreign-key indexes: 0`                                                                                              |
| PG focused      | `vendor/bin/pest Modules/Learning/tests`                                      | `{"tool":"pest","result":"passed","tests":21,"passed":21,"assertions":427,"duration_ms":8030}`                                |
| Local fresh     | PostgreSQL focused RefreshDatabase schema                                     | completed; separate full fresh seed belongs to hosted gate                                                                    |
| Locale          | `php scripts/agent/build-translation-catalogues.php`                          | 6673 keys each; consistent                                                                                                    |
| Build           | `npm run build:ssr`                                                           | exit 0                                                                                                                        |

## Screenshots

Private gallery `storage/agent-review/learning-L5b/index.html`: browser corrected synthetic result 90% to 80%, original 90% retained, internal reason invisible to learner. English staff confirmation/history and French dark phone result, plus responsive EN/FR light/dark matrix at 1440, 1180 and 390. No horizontal overflow or browser page errors. Screenshots are not committed to the public repository.

## Self-review against the guide

03 shared token surfaces, native dark modal backdrop, compact buttons; 04 English and French UI, original response locale retained; 05 explicit correction mode, cancel and confirmation, history separated from score, errors-only response. Remaining: separately scoped facilitator access, file response, reusable bank and credential review lifecycle.

## Data

One additive table with tenant-scoped attempt and membership foreign keys, unique revision and index. Migration rollback refuses to drop data with grade corrections. Original score and feedback kept in attempt, new correction appended. No owner database or seed data modified.

## Speed

At most 100 historical corrections per attempt, latest lookup indexed by tenant/attempt/revision, one bounded additional query per selected marking/learner result. No new queue or cache.

## Questions and gaps

Grade correction release is explicit; no retroactive credential mutation. Credential issuance and revocation are separate work. No real learner data, external providers, production deployment or workflow changes. Unsupported upload/bank features are not presented as complete.
