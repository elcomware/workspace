## What I did

L5a implements the real bilingual native assessment authoring, learner attempt and grading flow. It is an incremental slice, not a claim that L5 or the whole LMS is complete.

- Learning: immutable multilingual assessment versions, explicit publication before registration opens, exact hierarchical basis-point weights, choice and manual rubric scoring, policy-bound attempts, deadline enforcement, revision-checked saves and explicit marking/release actions (`Modules/Learning/app/Actions/*LearningAssessment.php`, `*LearningAttempt*.php`, `ReleaseLearningGrade.php`, `Services/AssessmentScoring.php`).
- Staff: connected Questions, Assessment policy and Translation review tabs; shared locale picker, assessment register and marking queue; real links from reviewed curriculum and Learning navigation (`Modules/Learning/resources/js/Pages/learning/{assessments,marking}.tsx`).
- Client: actual lesson links to assessments in the one account portal, question/answer controls, rich-text response, draft/reload, pending and released results. Correct answers are not supplied to the learner before marking; unsubmitted assessment answers are not flashed into session input. Access rechecks exact user/grant/release/lesson (`Modules/Portal`, `app/Contracts/Learning/ClientAssessments.php`).

## Checks

| Check           | Command                                                                                                                          | Real final output line                                                                                              |
| --------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Full tests      | `vendor/bin/pest --parallel --processes=4`                                                                                       | `{"tool":"pest","result":"passed","tests":1142,"passed":1018,"assertions":22608,"duration_ms":88433,"skipped":124}` |
| TS              | `npx tsc --noEmit`                                                                                                               | exit 0, no compiler output                                                                                          |
| PHPStan         | `vendor/bin/phpstan analyse --memory-limit=2G`                                                                                   | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint            | `vendor/bin/pint --test`                                                                                                         | `{"tool":"pint","result":"passed"}`                                                                                 |
| Frontend        | `npx vp check`                                                                                                                   | All 1433 files are correctly formatted; no warnings or lint errors in 588 files                                     |
| Module boundary | `php scripts/agent/xmod.php`                                                                                                     | `0 refs`                                                                                                            |
| Tokens          | `python3 scripts/agent/tokenize.py Modules/Learning/resources/css/learning.css Modules/Portal/resources/css/learning-player.css` | `TOTAL {} dry run`                                                                                                  |
| Media           | `php artisan media:doctor` (isolated fresh PG storage)                                                                           | `Media storage is healthy.`                                                                                         |
| Fresh           | `php artisan migrate:fresh --seed` (isolated PG scratch schema)                                                                  | exit 0; optional Learning/Reporting seeders not defined (warnings)                                                  |
| FK indexes      | `php artisan db:index-audit`                                                                                                     | `Missing foreign-key indexes: 0`                                                                                    |
| Focused PG      | `vendor/bin/pest Modules/Learning/tests`                                                                                         | `{"tool":"pest","result":"passed","tests":21,"passed":21,"assertions":390,"duration_ms":8360}`                      |
| Locale          | `php scripts/agent/build-translation-catalogues.php`                                                                             | 6664 keys each; Translation catalogues are consistent.                                                              |
| Build           | `npm run build:ssr`                                                                                                              | exit 0                                                                                                              |

## Screenshots

Private evidence gallery: `storage/agent-review/learning-L5/index.html` (delivered outside the public repository). Actual synthetic browser journey: EN author/FR content/assessment policy, learner timed rich response and draft reload, submission, marking, explicit release, 90% learner result. Captured 48 additional screenshots in EN/FR, light/dark, 1440/1180/390 for authoring, marking, result and linked course player. No horizontal overflow or browser page errors; inspected the galleries. Fixed a missing assessment link, copied-input accessible name, radio styling and oversized start button found in the actual walkthrough. Author and learner content language may be independent of interface language by design; marking retains the exact original response.

## Self-review against the guide

03: Shared Panel, Button, Combobox and attached TabList with token surfaces; compact action and queue rows. 04: new English and French keys; frozen assessment content and selected locale are distinct from UI preference. 05: explicit return to lesson/curriculum; accessible labels and validation. Long editor content scrolls normally. Detailed marking correction, reusable question bank and learner uploads are separate slices.

## Data

Additive migration `2026_12_25_180000_create_learning_assessments.php`. Three new tables, tenant/release composite identities and indexes; rollback refuses destruction of assessment history. No seeders or owner database changes. Fresh seeded isolated PostgreSQL scratch schema, no real learner data. Existing files in a separate SQLite browser scratch worktree are not the fresh media store.

## Speed

Assessment author list uses 15 rows; marking queue uses 20, with private answers only in selected attempt. Measured synthetic service calls: author 4 queries, marking 5, learner assessment projection 9. Composite indexes cover tenant/release/lesson, grant/version/attempt and marking state. Scoring is bounded by 100 questions, integer exact, no external calls. No new queues or cache.

## Questions and gaps

L5b still needs question bank reuse, file responses, scoped facilitators and append-only grade corrections. No completion/certificate or paid-course entitlement granted by this slice. Diagnostic/formative/summative supported; competency and additional evidence formats require follow-up. No live provider, deployment or policy change made.
