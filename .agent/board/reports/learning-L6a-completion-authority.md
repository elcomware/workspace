## What I did

Implemented actual completion policy, evidence evaluation, and immutable completion records. Manager explicitly selects no record, all lessons, or all lessons and passing summatives before opening an offering. Opening freezes exact reviewed subtree lesson IDs, required summative assessment versions/thresholds and the named highest-released-effective-score rule. A course containing summatives cannot silently use lesson-only completion. Pending/unreleased marks or missing evidence cannot qualify; genuine zero is not missing. Staff explicitly record qualifying completion once under organization/grant locks, and the learner sees only their own immutable record in the unified portal even when course access is suspended. A later corrected qualifying grade flags the record for review without overwriting historical values. No certificate PDF or automatic accreditation claim in this slice.

## Checks

| Check      | Command                                                                               | Real final output line                                                                                              |
| ---------- | ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Full suite | `vendor/bin/pest --parallel --processes=4`                                            | `{"tool":"pest","result":"passed","tests":1143,"passed":1019,"assertions":22749,"duration_ms":86531,"skipped":124}` |
| TS         | `npx tsc --noEmit`                                                                    | exit 0                                                                                                              |
| PHPStan    | `vendor/bin/phpstan analyse --memory-limit=2G`                                        | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint       | `vendor/bin/pint --test`                                                              | `{"tool":"pint","result":"passed"}`                                                                                 |
| Frontend   | `npx vp check`                                                                        | All 1442 files formatted and no warnings or lint errors in 591 files before report; rechecked                       |
| Boundary   | `php scripts/agent/xmod.php`                                                          | 0 refs                                                                                                              |
| Tokens     | `python3 scripts/agent/tokenize.py resources/css/design-system/learning-evidence.css` | TOTAL {} dry run                                                                                                    |
| Media      | `php artisan media:doctor` isolated seeded scratch storage                            | Media storage is healthy.                                                                                           |
| PG upgrade | `php artisan migrate --force` on previous seeded scratch schema                       | `2026_12_25_220000_create_learning_completion_records .. 21.73ms DONE`                                              |
| FK indexes | `php artisan db:index-audit`                                                          | Missing foreign-key indexes: 0                                                                                      |
| Focused PG | `vendor/bin/pest Modules/Learning/tests`                                              | `{"tool":"pest","result":"passed","tests":22,"passed":22,"assertions":531,"duration_ms":8019}`                      |
| Locale     | `php scripts/agent/build-translation-catalogues.php`                                  | 6717 keys each; consistent                                                                                          |
| Build      | `npm run build:ssr`                                                                   | exit 0                                                                                                              |

## Screenshots

Private gallery `storage/agent-review/learning-L6a/index.html`. Actual manager set summative completion, learner completed lessons but did not qualify, manager released 90%, recorded the qualifying evidence, later correction to 60% triggered review flag while original 90% snapshot remained, course suspension did not remove private record. Seven workflow screenshots plus 48 final responsive EN/FR light/dark 1440/1180/390 views inspected; no browser errors or horizontal overflow. Improved course completion into compact expandable summary and current vs recorded comparison into equal side-by-side cards only when needed.

## Self-review against the guide

03 shared token surfaces, slim summary, shared panels, native dark confirmation backdrop; 04 EN/FR controls and exact recorded content locale; 05 contextual navigation, explicit recorded vs current evidence and missing/pending outcomes. Staff completion details accessible from registration row, no fake download or credential claim.

## Data

Two additive tables for policy and immutable records, frozen release and grant relationships. No changes to owner database or historical credentials. Scratch PG focused fresh migrations and upgrade of previous seeded scratch schema. Original record remains immutable even if a new attempt is started or grade corrected; reviewed issuance/revocation is next.

## Speed

Bounded maximum 100 required summative versions, query limits applied before reading version JSON; current completion reads fixed-size progress and effective-grade query using max correction revision per attempt. Learner course projection reuses already-read completed lesson IDs. My Learning lists linked completion IDs in its existing paginated query, no per-row query. Record review uses one grouped revision lookup for all frozen attempts. No cache or queue in this slice.

## Questions and gaps

Next: approved document rendering, exact private PDF, certificate review/supersession/revocation and transcript. Cohort attendance/schedule, paid enrolment, language and further production-readiness items remain independent. No live payments, deployment or personal data.
