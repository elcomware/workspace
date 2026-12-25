## What I did

Managers can assign or remove active staff as facilitators for an exact offering. Facilitators see only the Learning Marking navigation and their scoped submitted attempts. They may mark and access selected submitted evidence, not author or publish assessments, access another offering, review internal correction reasons, or manually release/correct grades. The original published immediate/explicit feedback rule is retained. Removal or inactive membership cuts off access; prior marks persist. The server revalidates scope inside the marking transaction; assignment/revocation is audited.

## Checks

| Check      | Command                                                               | Real final output line                                                                                              |
| ---------- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Full suite | `vendor/bin/pest --parallel --processes=4`                            | `{"tool":"pest","result":"passed","tests":1143,"passed":1019,"assertions":22701,"duration_ms":94381,"skipped":124}` |
| TS         | `npx tsc --noEmit`                                                    | exit 0                                                                                                              |
| PHPStan    | `vendor/bin/phpstan analyse --memory-limit=2G`                        | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint       | `vendor/bin/pint --test`                                              | rechecked before push                                                                                               |
| Frontend   | `npx vp check`                                                        | All 1437 files correctly formatted, no warnings or lint errors in 588 files before report; rechecked                |
| Boundary   | `php scripts/agent/xmod.php`                                          | 0 refs                                                                                                              |
| Tokens     | No CSS changed                                                        | not applicable                                                                                                      |
| Media      | `php artisan media:doctor` (seeded PG scratch storage)                | Media storage is healthy.                                                                                           |
| Upgrade    | `php artisan migrate --force` on previously seeded scratch PostgreSQL | `2026_12_25_210000_create_learning_facilitators .. 7.59ms DONE`                                                     |
| FK indexes | `php artisan db:index-audit`                                          | Missing foreign-key indexes: 0                                                                                      |
| PG focused | `vendor/bin/pest Modules/Learning/tests`                              | `{"tool":"pest","result":"passed","tests":22,"passed":22,"assertions":483,"duration_ms":8923}`                      |
| Locale     | `php scripts/agent/build-translation-catalogues.php`                  | 6696 keys each; consistent                                                                                          |
| Build      | `npm run build:ssr`                                                   | exit 0                                                                                                              |

## Screenshots

Private gallery `storage/agent-review/learning-L5b4/index.html`: actual manager assigned a separate synthetic staff user through the offering workbench, facilitator saw own scoped queue (different offering 404), marked at 78%, manager released result, removal caused immediate access denial. Four workflow screenshots plus 24 EN/FR light/dark 1440/1180/390 assignment and scoped marking screenshots; inspected, no browser page errors or horizontal overflow.

## Self-review against the guide

03 shared Panel/Button and dark modal; 04 bilingual interface, frozen learner response locale; 05 scoped nav without dead author/overview links, explicit removal confirmation. Candidate search bounded at 20 matching active members. No facilitator access outside assigned offering; unrelated workspace menus are outside this slice.

## Data

Additive one-table membership/offer assignment with composite tenant foreign keys and indexes; existing assessment, marks and learner grants unchanged. Assignment state changes recorded in audit history; rollback refuses to drop records. No owner database changes. Fresh PG focused tests and upgrade on isolated seeded scratch schema.

## Speed

One indexed navigation existence query for a non-manager active membership, no query for managers; marking queue uses SQL EXISTS over offering grant and assignments, no per-row permission lookup. Current assignment list bounded at 100, candidate results 20. No queue or cache.

## Questions and gaps

Facilitator marking authority is now scoped; cohort calendar/attendance and delivery administration are separate. Credential completion rules and issuance, paid course entitlement, privacy/retention and operational readiness remain.
