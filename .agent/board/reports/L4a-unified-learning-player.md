## What I did

Delivered the first native learner dashboard, exact reviewed course path, lesson reader, shared locale-independent lesson progress, and protected native resource download inside the existing client portal. Learning now appears alongside authorized project and purchasing controls; no separate account or staff shell. The client dashboard shows real owned learning participation rather than asking a learner-only user to obtain a project grant.

- Neutral ClientLearning contract and LearningPlayer: current verified account, active grant, exact release and offered subtree; other programme courses, staff teaching plan and internal media IDs are not projected.
- Private learner resource endpoint requires current grant and exact lesson/resource index. Clean, private pinned Media asset is rechecked immediately before streaming; stale access cannot begin a fresh download. This is file download, not verified video playback.
- Idempotent lesson-marked-complete record per grant/node, shared across language selection. No completion certificate or assessment pass inferred from lesson progress.
- Additive progress migration and backfilled lesson counts from previous pinned offerings. Backfill is bounded and tested on a previously created offering; null remains unknown rather than fake zero.
- ClientShell learning navigation from actual registrations; learning pages retain own project links and commerce entry, existing commerce pages get bounded authorized project links, existing project pages retain the commerce entry where eligible. Staff previews remain read-only and do not receive learner menus.

## Checks

| Check                       | Command                                                                                                                                     | Real final output line                                                                                              |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Full Pest                   | `vendor/bin/pest --parallel --processes=4`                                                                                                  | `{"tool":"pest","result":"passed","tests":1138,"passed":1014,"assertions":22471,"duration_ms":97537,"skipped":124}` |
| Learning focused PostgreSQL | `vendor/bin/pest Modules/Learning/tests`                                                                                                    | 17 passed, 253 assertions                                                                                           |
| TypeScript                  | `npx tsc --noEmit`                                                                                                                          | Exit 0                                                                                                              |
| PHPStan                     | `vendor/bin/phpstan analyse --memory-limit=2G`                                                                                              | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint                        | `vendor/bin/pint --test`                                                                                                                    | `{"tool":"pint","result":"passed"}`                                                                                 |
| Frontend                    | `npx vp check`                                                                                                                              | 1428 formatted, 584 lint clean                                                                                      |
| Module isolation            | `php scripts/agent/xmod.php`                                                                                                                | 0 refs                                                                                                              |
| Tokens                      | `python3 scripts/agent/tokenize.py Modules/Portal/resources/css/learning-player.css Modules/Portal/resources/css/learning-registration.css` | TOTAL {} dry run                                                                                                    |
| Fresh scratch seed          | Guarded PostgreSQL `migrate:fresh --seed`                                                                                                   | Exit 0                                                                                                              |
| Media                       | Scratch `php artisan media:doctor`                                                                                                          | Media storage is healthy.                                                                                           |
| Index audit                 | Scratch `php artisan db:index-audit`                                                                                                        | Missing foreign-key indexes: 0                                                                                      |
| Owner database              | Not run                                                                                                                                     | No owner data modified                                                                                              |

Client and SSR builds succeeded on final source. EN and FR 6591 keys. Tests cover own portal home/link, offered subtree only, private teacher text absent, other grant forbidden, cross-locale idempotent progress, native download versus generic Media denied, suspension before new request and before pending stream emits bytes, and previous offering backfill.

## Screenshots

Private owner evidence `storage/agent-review/learning-L4a/` includes eight actual browser screenshots: unified client home, My learning, course player, resources, marked lesson progress, language switch preserving progress, French dark mobile course and resources. Actual private PNG download SHA-256 matched synthetic original. The browser showed one client shell, no staff view or staff-only plan, zero page errors and horizontal document overflow. Refined mobile tree indentation/panel containment and progressed bar; corrected French “Leçon terminée.”

## Self-review against the guide

Shared connected tabs, collapseable path, cream/chiseled forms, small progress indications, bilingual labels, no duplicated staff controls. Learner-only portal no irrelevant project empty-state. Native video streaming, seeking and timed captions are not verified; downloads and transcripts are supported. Individual pedagogical prerequisite settings, lesson notes and assessment-aware progress rules are later slices, not invented by this implementation.

## Data

Additive learning_progress table and nullable offering lesson count backfill, bounded historical snapshot reads; no owner DB or real learner information. Review release and grant identity retained; no edits to frozen releases.

## Speed

Owned learning page bounded to 12 with indexed registration and grant lookups, counted progress using the existing grant/node index. Course authorization reads bounded exact snapshot, one progress query, exposes only selected node body and authorized subtree metadata, not all lesson text. Native download rechecks clean private asset and current grant; no process-local cache for protected data.

## Questions and gaps

L3b paid course selection/claim and cohort schedule/waitlist remain separate from free approvals. L5 assessment, L6 completion/credentials, L7 full acceptance and operational lifecycle. No real provider, mail, payments, deployment or DNS changes.
