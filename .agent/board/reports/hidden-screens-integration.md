# Hidden screens · integration verification

## What I did

Integrated eight independently verified feature branches (#380–#387) on the approved base, retaining their histories. My Work contains Tasks, Calendar and My objectives; Direction retains permission-scoped review and organizational Strategy. Matched the approved Calendar, contribution workbench, B4W, CMS and Page Builder layouts using actual application records. The CMS uses real per-locale published URLs and private proof; Page Builder renders the actual page without chrome and keeps full preview separate. Shared attached tabs and modal styling use the approved compact geometry, cream surfaces and dark scrim.

Resolved the overlapping personal-work toolbar removal by keeping contextual agenda links but moving the Calendar and My objectives destinations to the sidebar only. Kept both design-standard additions and the complete canonical translation catalogues. No workflow, lockfile or environment-file changes.

## Checks

| Check                                                     | Command                                                             | Real final output line                                                                                                        |
| --------------------------------------------------------- | ------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Whole frontend formatting and lint                        | `npm run check`                                                     | `pass: All 1268 files are correctly formatted`; `pass: Found no warnings or lint errors in 534 files`                         |
| TypeScript                                                | `php artisan wayfinder:generate --with-form`; `npm run types:check` | `tsc --noEmit`, exit 0                                                                                                        |
| Client/SSR build                                          | `npm run build:ssr`                                                 | `✓ built in 2.68s` (SSR)                                                                                                      |
| Node regression tests                                     | `node --test scripts/agent/*.test.mjs`                              | `tests 109; pass 109; fail 0`                                                                                                 |
| Module isolation                                          | `php scripts/agent/xmod.php`                                        | `0 refs`                                                                                                                      |
| Token workflow                                            | `python3 scripts/agent/tokenize.py`                                 | `TOTAL {} dry run`                                                                                                            |
| Translations                                              | `php scripts/agent/build-translation-catalogues.php --check`        | `en: 5770 translation keys; fr: 5770 translation keys; Translation catalogues are consistent.`                                |
| Media                                                     | `php artisan media:doctor`                                          | `Media storage is healthy.`                                                                                                   |
| Scratch SQLite                                            | `php artisan migrate --seed --force`                                | exits 0, dedicated `hidden-integration-synthetic.sqlite`                                                                      |
| Pest, PHPStan, Pint, PostgreSQL migration and index audit | GitHub Actions                                                      | Individual branches passed their full checks at the initial integrated checkpoint; final exact combined CI is the merge gate. |
| Owner database                                            | not executed                                                        | No owner or production database touched.                                                                                      |

## Screenshots

Integrated browser smoke: 22 actual views, 11 screens at EN/light/1440 and FR/dark/390, no console page errors or document overflow. Includes Tasks, all four Calendar views, My objectives, oversight, B4W entry, CMS Design, Page Builder canvas and Strategy objective dialog. Additional synthetic full published B4W fixture produced exactly 3.15/5, attainment 2; worker mobile verified personal objectives visible and oversight absent. Individual feature reports record the wider screenshot matrices and real workflow checks. All evidence uses synthetic data and is available from the accompanying review evidence archive.

## Self-review against the guide

The existing tokenized layout and shared controls remain the source of truth; no new one-off locale buttons. User feedback on modal secondary buttons, tab baseline flow and focus outlines is handled as narrow shared component refinements. The last focus-only adjustment uses a single high-contrast inset contour, leaving resting and primary styles unchanged, with a forced-colors fallback; three focused regression checks pass. Earlier combined browser smoke was repeated after the rounded tabs and secondary-button correction: 22/22 views and worker/scorecard workflow passed. Existing authorized scope, draft safety, keyboard focus and application workflows remain; no fictional demonstration data added to live pages. Real native ARM and production-mode container runtime are outside this review.

## Data

No migration or seeder changes. Only the dedicated scratch SQLite database and in-memory browser test records were created. Hosted PostgreSQL fresh install is covered by CI. No owner or production database was read or changed.

## Speed

No indexes added, new queue jobs, or cache invalidation in this integration. Individual reports document bounded permission checks, locale URLs and existing query tests. No new performance claim beyond those tests.

## Questions and gaps

Final combined Actions run must be green before merge. Native ARM staging rehearsal, production launch approval, public content/legal review remain separate. No deployment or DNS changes.
