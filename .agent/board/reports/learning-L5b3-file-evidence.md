## What I did

Native file-response assessment question type with rubric marking. The learner uploads PDF, PNG or JPEG through the existing portal, selects the private uploaded response, saves/reloads the draft and submits it. Server locks the current grant and attempt, checks exact version and question, detects MIME, limits size to 8 MiB per file, max ten file questions and 30 files/80 MiB per attempt, deduplicates identical content, stores opaque immutable private objects and SHA-256. The selected file must belong to that attempt/question. Staff can download only the submitted selection for an authorised attempt, not draft evidence. No public links, inline rendering or execution; attachment-only downloads. No malware scanner is installed: approved operational scanning and retention remain future readiness checks.

## Checks

| Check      | Command                                                       | Real final output line                                                                                              |
| ---------- | ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Full suite | `vendor/bin/pest --parallel --processes=4`                    | `{"tool":"pest","result":"passed","tests":1143,"passed":1019,"assertions":22679,"duration_ms":91812,"skipped":124}` |
| TS         | `npx tsc --noEmit`                                            | exit 0                                                                                                              |
| PHPStan    | `vendor/bin/phpstan analyse --memory-limit=2G`                | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint       | `vendor/bin/pint --test`                                      | rechecked before push                                                                                               |
| Frontend   | `npx vp check`                                                | All 1436 files correctly formatted; no warnings or lint errors in 588 files before report; rechecked                |
| Boundary   | `php scripts/agent/xmod.php`                                  | 0 refs                                                                                                              |
| Tokens     | No CSS changed                                                | not applicable                                                                                                      |
| Media      | `php artisan media:doctor` seeded PG scratch storage          | Media storage is healthy.                                                                                           |
| Upgrade    | `php artisan migrate --force` on previously seeded scratch PG | `2026_12_25_200000_create_learning_attempt_evidence .. 8.02ms DONE`                                                 |
| FK indexes | `php artisan db:index-audit`                                  | Missing foreign-key indexes: 0                                                                                      |
| PG focused | `vendor/bin/pest Modules/Learning/tests`                      | `{"tool":"pest","result":"passed","tests":22,"passed":22,"assertions":461,"duration_ms":8511}`                      |
| Locale     | `php scripts/agent/build-translation-catalogues.php`          | 6686 keys each; consistent                                                                                          |
| Build      | `npm run build:ssr`                                           | exit 0                                                                                                              |

## Screenshots

Private gallery `storage/agent-review/learning-L5b3/index.html`. Actual author created English/French file question, learner uploaded a synthetic PNG, saved and reloaded draft, submitted, verified staff download SHA-256 identical and released 85% rubric result. Four workflow screenshots plus 36 final EN/FR, light/dark, 1440/1180/390 screenshots with final compact shared upload Button; no horizontal overflow or browser errors. Inspected screenshots. Actual source file is synthetic only.

## Self-review against the guide

03 shared upload button, no visible browser-native file control; 04 EN/FR labels and frozen content per attempt; 05 existing attached tabs, private draft and explicit marking. Tests reject wrong question, foreign learner and tenant, missing reference, late upload and unsupported MIME. Repeated identical upload does not multiply stored data. Employer/provider-specific evidence types and antivirus are not claimed.

## Data

One additive tenant/attempt evidence table, immutable model, unique public key, exact storage key under private non-public root, FK index. No seed changes or owner's data touched. Scratch PG migrations and existing seeded media health verified. No automated deletion of evidence without retention/hold policy. Media doctor scans only numeric top-level Media roots; Learning uses a separate private path, so it is not a Media orphan.

## Speed

Bounded 30 evidence records per attempt, single selected-record lookup for download; selected marking projection adds one bounded query. Draft/submit validate selected keys in one query, no per-question SQL. Upload size/content validation occurs inside existing lock; private binary is not returned in page props. No application cache or queue. File-backed object storage adapter and independent evidence inventory/retention are outstanding.

## Questions and gaps

Scoped facilitators, credential rule/issue/revocation, paid entitlement, cohort timetable and operational lifecycle remain. No live service, payments, deployment or production data changes.
