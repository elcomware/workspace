# P6b.3 · Manager questionnaire moderation workbench

## What I did

Managers can reach a private moderation workbench from questionnaire management, configure a scoring policy before first moderation, choose published rubric levels against submitted evidence, save an unreleased moderation draft and append a correction. Scores use locale formatting with exact values retained; the policy freezes on first moderation.

- `QuestionnaireModerationController.php` and module routes: bounded manager-only read, no-store/no-referrer, JSON-only bounded mutations. No raw digest, reviewer identifier or reason in the response.
- `questionnaire-manage.tsx`, `questionnaire-moderation.tsx` and scoped CSS: compact policy, subject, evidence and draft controls with help tips; French copy and shared formatting.
- `QuestionnaireModerationSnapshotTest.php`: role and tenant isolation, no flash of private reason, frozen policy, correction and unchanged original response.

## Checks

| Check                                          | Command                                                                                                             | Real final output                                        |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| Targeted SQLite                                | `php vendor/bin/pest tests/Feature/Workspace/Strategy/QuestionnaireModerationSnapshotTest.php`                      | `"result":"passed","tests":1,"passed":1,"assertions":77` |
| Targeted PostgreSQL 17                         | same targeted command against disposable PostgreSQL                                                                 | 1 passed, 77 assertions                                  |
| PHPStan                                        | `php vendor/bin/phpstan analyse --memory-limit=2G --no-progress`                                                    | `[OK] No errors`                                         |
| Pint                                           | `php vendor/bin/pint --test`                                                                                        | passed                                                   |
| Frontend                                       | `npx vp check --fix` on touched files; `npm run check`                                                              | no warnings or lint errors                               |
| Types                                          | `npm run types:check`                                                                                               | `tsc --noEmit`, exit 0                                   |
| SSR                                            | `npm run build:ssr`                                                                                                 | `✓ built in 2.40s` (SSR output)                          |
| Module boundary                                | `php scripts/agent/xmod.php`                                                                                        | `0 refs`                                                 |
| Tokens                                         | `python3 scripts/agent/tokenize.py Modules/Performance/resources/js/Pages/performance/questionnaire-moderation.css` | `TOTAL {} dry run`                                       |
| Full hosted Pest/fresh PostgreSQL              | exact PR CI                                                                                                         | pending                                                  |
| Local media doctor/index audit/full fresh seed | not repeated for this UI-only slice                                                                                 | release gate remains                                     |

## Screenshots

Local actual Chromium, disposable synthetic data: EN policy and moderation at 1440, FR dark moderation at 390, inspected. Browser exercised create policy, select rubric, save draft (66.67 displayed, exact 66.666667 tooltip; development 64), frozen policy, correction (development 17), French localisation and no horizontal overflow or console errors. Remaining viewport/theme permutations and permanent gallery belong to full release visual gate.

## Self-review against the guide

Shared controls, colour tokens, compact score cards, bilingual roles and locale decimal separators. No native select. User-authored example evidence and grade codes remain unchanged when locale changes. The full visual matrix is not yet complete.

## Data

No migration or seeder changes. Disposable SQLite and PostgreSQL only; no owner's database touched.

## Speed

Bounded subject cursor 25, bounded input and scoped detail; no queue or cache. No new index; comprehensive query measurement remains a release gate.

## Questions and gaps

No result release, acknowledgement or automatic nine-box classification. The score is internal moderation only. Independent review and exact hosted CI required before merge.
