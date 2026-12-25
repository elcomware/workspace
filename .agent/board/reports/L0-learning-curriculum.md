# L0 · Native learning curriculum foundation

## What I did

Added the first independently testable Learning module, with stable programme/course/module/unit/lesson identity, separate reviewed localized text, bounded authoring, and immutable release snapshots. Updated the C8 roadmap to acknowledge the owner's approved native LMS direction and record L0–L7 in `.agent/tasks/learning-native-implementation.md`. No operational enrolment, learner or publishing UI is advertised yet.

- `Modules/Learning/database/migrations/2026_12_25_130000_create_learning_curriculum.php` creates tenant-scoped nodes, translations and releases, composite relationships and indexes.
- `Modules/Learning/app/Actions/` manages creation, version-bound translation save/review and publication, with access-admin-only transaction authority and ID/state audit; editing source flags other translations for review, without changing a released snapshot.
- `Modules/Learning/tests/Feature/CurriculumTest.php` covers the schema, hierarchy, multilingual identity, version freeze, stale writes, invalid parent, foreign tenant and ordinary staff denial, actual composite FK.
- `lang/catalogues/{en,fr}/learning.json` owns all new messages; regenerated Laravel dictionaries. No workflow or lockfile change.

## Checks

Actual local run on the code tree in PR #497; original head `584f51ad43be33ba1bfe8a0e3f6a512611e7844e`, tree `0b095a3af6de7d67add5766f52e6e5bcd8891f85`. Development environment uses PHP 8.4.27, actual scratch PostgreSQL 17.12; hosted PG18 remains independent.

| Check          | Command                                                             | Real final output                                                                                                   |
| -------------- | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Red            | Focused schema test, before implementation                          | Failed asserting that false is true.                                                                                |
| SQLite         | `vendor/bin/pest Modules/Learning/tests/Feature/CurriculumTest.php` | 5 passed, 19 assertions                                                                                             |
| PostgreSQL     | Same focused test, actual scratch DB                                | 5 passed, 19 assertions                                                                                             |
| Full Pest      | `vendor/bin/pest --parallel --processes=4`                          | `{"tool":"pest","result":"passed","tests":1126,"passed":1002,"assertions":22237,"duration_ms":93487,"skipped":124}` |
| Types          | `npm run types:check`                                               | `tsc --noEmit`, exit 0                                                                                              |
| PHPStan        | `vendor/bin/phpstan analyse --memory-limit=2G`                      | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint           | `vendor/bin/pint --test`                                            | `{"tool":"pint","result":"passed"}`                                                                                 |
| Frontend check | `npm run check`                                                     | All 1406 files correctly formatted; no warnings or lint errors in 570 files                                         |
| Modules        | `php scripts/agent/xmod.php`                                        | `0 refs`                                                                                                            |
| Tokens         | `python3 scripts/agent/tokenize.py`                                 | `TOTAL {}`                                                                                                          |
| Catalogues     | `php scripts/agent/build-translation-catalogues.php --check`        | en: 6446; fr: 6446; Translation catalogues are consistent.                                                          |
| Client/SSR     | `npm run build:ssr`                                                 | `✓ built in 3.60s`; `✓ built in 3.26s`                                                                              |
| Scratch fresh  | `php artisan migrate:fresh --seed --force`                          | exit 0 in separate `elcomware_freshcheck` schema; Learning has no demo seeder deliberately                          |
| Repeat migrate | `php artisan migrate --force` on same scratch                       | Nothing to migrate.                                                                                                 |
| Index audit    | `php artisan db:index-audit`                                        | Missing foreign-key indexes: 0                                                                                      |
| Media          | `php artisan media:doctor` on clean fresh schema                    | Media storage is healthy.                                                                                           |

Initial local suite failed because the scratch PHP install lacked GD and had a low memory limit. After providing GD and 512 MiB per PHP worker, the full rerun above passed. Initial repeated scratch-schema doctor found old test assets; using an independently isolated fresh schema with pg_trgm and GD yielded zero orphans and missing renditions. No code or workflow bypass was added. Hosted code-head CI completed successfully: [run 51787030903](https://github.com/elcomware/workspace/actions/runs/51787030903). A final report-only commit needs its own green head before merge.

## Screenshots

Not applicable for L0; no new routes or UI were introduced. L1 and later require real en/fr browser captures at 1440, 1180 and 390, with light/dark and actual workflow tests.

## Self-review against the guide

No new visual styles, no cross-module imports, plain localized backend messages. Tests verify no second account system is introduced; no fictitious course, learner, grade or certificate appears in the real app. Authoring permission is initially access.manage only, not an HR role.

## Data

Three new additive tables with tenant-composite FKs, positive checked revisions and kind/state checks on PostgreSQL. No production or owner development DB touched. Scratch only. No demo learner or content seed; no production course publication. Rollback refuses to drop any learning history; use approved backup restore for populated history.

## Speed

Parent/position/index serves bounded ordered tree reads and migration FK audit; translation node/locale and release root/revision unique indexes serve scoped reads. Author actions serialize under current verified authority and organization row lock; release limits 500 nodes/12 languages, 500,000 content characters, at most five level queries plus one bounded translation query. No per-row queries in release. No cache, queues, provider or assets yet. Staff page query budgets belong to L1. Do not claim a production workload benchmark.

## Questions and gaps

L1–L7 remain implementation work: real staff UI and delegated learning permissions, curriculum editor and pedagogy, resources, enrolment/commerce bridge, one portal, assessment and records, certificates, operational lifecycle and final screen verification. No real payment or deployment authorized. Keep independent grants; use existing TabList/EditorTabs and one canonical staff navigation. Course fallback and verified third-party media/SSO are later policy/adapter decisions; do not invent accreditation, cutoff or retention terms.
