## What I did

Implemented the owner-approved Calendar concepts at `/work/{organization}/my-work/calendar` on the existing private, permission-scoped feed. Existing Month, Week and Agenda views now have a shared attached TabList, compact date navigation and semantic colour by real event kind. Day is a new one-day feed with a selected occurrence inspector; no new task or calendar CRUD is implied.

- `Modules/Delivery/app/Http/Controllers/MyWorkCalendarController.php`: Day has a single civil date, previous/next one day, existing 1900–2100 limits, existing account/tenant/view-bound cursor and no-store headers.
- `resources/js/pages/dashboard/calendar-logic.ts`, `resources/js/pages/my-work-calendar.tsx`, `calendar.css`: truthful dated deadlines/all-day tasks separate from timed personal occurrences. Pinned timezone local clock placement uses the actual UTC interval; DST discontinuities and local overnight intervals that cannot be plotted as truthful wall-clock blocks are listed with both exact endpoints. Non-hour offsets, UTC-midnight crossing, overlapping lanes, outside-focus early/late tasks, full 24-hour grid and accessible task-detail list are covered. Existing task creation only supports same civil-date start/end; no new overnight editing semantics.
- Month shows two compact events and an exact additional-count control, selecting a date exposes every entry on the current page. Agenda groups civil days and uses a compact date-jump mini-month. Week shows actual per-page kind counts only, and timed focus hours keep outside-focus tasks visible; Full day displays every plottable interval. Day inspector gives actual title, kind, date, timing, zone and source. Personal task actions return to My work or existing optional Google sharing; assigned, goal and campaign links retain existing source destinations. No fictional status/record/connection or notes exported.
- `personal-work.tsx`: existing Calendar links preserve allowlisted My work tab, mode, filter, page and agenda month in validated return preferences. Back to My work fixes the dashboard destination; unknown fields and arbitrary URLs ignored.
- `personal-work-form.tsx`, `personal-work.css`: layout-only recurring creation dialog with aligned title/date/repeat, weekly weekday selection alongside interval, optional timing, notes, project/goal, and compact footer. Existing occurrence edit remains title/due date only with read-only notes; no invented series or time editor. Shared dialog/backdrop and angled tab styling remain the shared design-system integration lanes.
- New canonical `lang/catalogues/{en,fr}/calendar-workbench.json` with generated language dictionaries; no hardcoded untranslated labels.
- `scripts/agent/calendar-premium.test.mjs`, `tests/Feature/WorkspaceCalendarTest.php`: origin parameter allowlist, offset/time/DST/overnight layout, collision, focus/full-day range, HTTP Day bounds and scope, preserved pinned UTC timestamps and cross-view cursor refusal.

## Checks

| Check                  | Command                                                        | Real final output line                                                                                      |
| ---------------------- | -------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| PHP suite              | Hosted exact initial head 36c9dbf, run 51710400890             | completed, success (all checks in hosted workflow); final refinement head will receive its own hosted check |
| TypeScript             | `npm run types:check`                                          | exit 0, `tsc --noEmit`                                                                                      |
| PHPStan                | initial hosted run 51710400890                                 | success; PHP sources unchanged in refinements                                                               |
| Pint                   | initial hosted run 51710400890                                 | success; PHP sources unchanged in refinements                                                               |
| Whole frontend         | `npm run check`                                                | All 1243 files correctly formatted; no warnings or lint errors in 521 files                                 |
| Module boundaries      | `php scripts/agent/xmod.php`                                   | 0 refs                                                                                                      |
| Token gate             | `python3 scripts/agent/tokenize.py`                            | TOTAL {} dry run                                                                                            |
| Media doctor           | `php artisan media:doctor` on isolated synthetic SQLite        | Media storage is healthy.                                                                                   |
| Fresh install          | scratch synthetic SQLite, `php artisan migrate --seed --force` | exit 0; no owner database used                                                                              |
| Owner database migrate | not run                                                        | no migrations in this task; never touched the owner's database                                              |
| PostgreSQL index audit | not run locally                                                | no schema change; initial hosted workflow's PostgreSQL migration/seed passed                                |
| Browser                | actual entry point, synthetic app                              | 48 calendar captures EN/FR, light/dark, 1440/1180/390; viewport widths match; no page errors                |
| JS calendar tests      | `node --test scripts/agent/calendar-premium.test.mjs`          | 4 passed, 0 failed                                                                                          |
| Canonical locales      | `php scripts/agent/build-translation-catalogues.php --check`   | 5719 paired keys, Translation catalogues are consistent.                                                    |
| Build                  | `npm run build:ssr`                                            | client and SSR built; existing runtime font-path warnings only                                              |

The local static runtime is PHP 8.6.1 with production locked dependencies; the project dev suite uses the hosted supported runtime. I did not alter Composer/platform constraints.

## Screenshots

Real browser captures on fresh synthetic review data in `Calendar-premium-verification.zip`, gallery `index.html`. Four views x two languages x two themes x three widths = 48 captures, plus actual weekly new-task dialog. Browser interaction proof: busy date selected, 5 actual entries revealed; focus timeline 3 slots, Full day 5 including both early/late; Back restored overdue filter; real weekly task created through existing form in scratch database and appeared on the next Friday in Calendar. No page errors. Initial immediate slot-count assertion was premature before hydration; re-run waited for actual rendered slot and toggle state.

Date and theme preferences are real server/user values in the isolated synthetic account. Google sharing shows actual disabled configuration; no connection or provider write attempted. Nearby-day illustrative mockups were not implemented as a new extra projection in Day: Day reads exactly one authorized date, users can switch Week/Month/Agenda.

## Self-review against the guide

Used shared TabList, Panel, Button, DateField and HelpTip; no separate angled-tab implementation or modal overlay tokens. The separate shared-shell/tab/modal work may change final global appearance and should be checked at integrated head. Short-duration timetables keep true geometry and full accessible names; avoid clipped second lines and show selected task context and expandable full detail list. The compact month shows more-count selection instead of vertically expanding a full calendar row; the left source remains truthful.

## Data

No schema/migration or seed source changes. Only scratch SQLite and separate storage created for review; added synthetic task occurrences and exercised one synthetic recurring task. No real employee/customer/finance data, no staging/production changes.

## Speed

No new index, cache or queue. Existing authorized date-range feed, cursor and query boundaries unchanged. Day uses one bounded range query feed, same sources and pagination. Existing query count test compares 25 versus 500 records; new day HTTP scope test extends existing tests. Calendar layout groups/collides only currently projected at-most-100 rows, no per-record API calls. Google sharing remains existing optional connection status and explicit action per eligible occurrence.

## Questions and gaps

Final exact hosted CI must complete before merge. Shared angled tabs and dark modal backdrop will be applied through existing design-system integration, not duplicated locally. The approved raster references are design intent; real schedules and authorized available records determine the content. No day calendar editing, external sync or unsupported occurrence recurrence editor introduced.
