# Ecosystem, My Work and Inbox visual review

## What I did

Implemented the three owner-approved raster concepts in the actual application. The reference is the shared connected tab panel from Direction, not a detached tab strip.

- Ecosystem: attached route tabs and shared panels; connected public website and client portal cards, real 3-column business module map, data and provider cards, real CMS/project counts, tooltips and local-preview states. All original links and finance access guard retained. Existing client journey stays inside the same panel.
- My Work: attached Personal tasks/Assigned to me tabs; grouped open task list, existing filters/status/board/pager/editor, scoped agenda and miniature month preview using only authorized personal items on the current page. Existing full calendar and Google Calendar state are retained. No claimed provider synchronization or invented checkbox actions.
- Inbox: attached Inbox/All threads/Mail queue tabs; existing selection/search/unread, actual contact/channel, selected brief and grouped message history, client preview and existing reply composer. Draft retention across tabs is preserved. No external delivery, new attachment action, draft backend, or rich-text feature was invented.

## Checks

| Check                  | Command                                                                           | Real final output                                                                                                |
| ---------------------- | --------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Pest                   | `vendor/bin/pest --parallel`                                                      | `{"tool":"pest","result":"passed","tests":848,"passed":824,"assertions":19083,"duration_ms":84311,"skipped":24}` |
| TypeScript             | `npm run types:check`                                                             | No TypeScript diagnostics.                                                                                       |
| PHPStan                | `vendor/bin/phpstan analyse --memory-limit=2G`                                    | `{"tool":"phpstan","result":"passed","errors":0}`                                                                |
| Pint                   | `vendor/bin/pint --test`                                                          | `{"tool":"pint","result":"passed"}`                                                                              |
| Frontend               | `npm run check`                                                                   | All 1186 files correctly formatted; no warnings or lint errors in 495 files (before report added).               |
| Modules                | `php scripts/agent/xmod.php`                                                      | `0 refs`                                                                                                         |
| Tokens                 | `python3 scripts/agent/tokenize.py` on four changed CSS files                     | `TOTAL {} dry run`                                                                                               |
| Media                  | `php artisan media:doctor`                                                        | `Media storage is healthy.`                                                                                      |
| Fresh install          | Isolated SQLite migration and seed                                                | Completed; hosted PostgreSQL gate is required.                                                                   |
| Owner database         | Not run                                                                           | No database schema or real data changes.                                                                         |
| PostgreSQL index audit | Not run locally                                                                   | Hosted PostgreSQL gate required.                                                                                 |
| Source guards          | `node --test scripts/agent/{ecosystem-layout,inbox-tabs,my-work-layout}.test.mjs` | Six passed.                                                                                                      |
| Build                  | `npm run build:ssr`                                                               | Client and SSR built successfully.                                                                               |

## Screenshots

Actual local browser review: 24 screens, EN/light and FR/dark, widths 1440, 1180 and 390 across Ecosystem map, journey, My Work and Inbox. The owner received actual 1586px previews. Isolated synthetic data only.

Runtime: system map nine module links, five provider preview links; keyboard route tabs, journey stage and browser Back. Personal task created through UI and three more via the existing internal controller in scratch only; four persisted rows and agenda items, list/board and keyboard work tabs. Inbox selected actual seeded thread, traversed all three tabs and retained unsent draft. No browser errors or horizontal viewport overflow.

## Self-review against the guide

The three real tab families use the same shared TabList and enclosing frame. Existing light/dark tokens, access checks, current-page scope and data are used. The system map's provider marks use the existing approved provider component, including the authentic permitted Slack icon and functional pictograms for providers where logo use is not approved; the raster proposal is not a source of logo rights. Calendar mini-month is intentionally only a preview of the current authorized page; the actual Calendar action provides the full view. Stored record names and user-authored message text are not automatically translated. The site/portal links and original existing module destinations are preserved, including finance restriction.

## Data

No migrations, new seeders or production writes. Four demo task fixtures created only in isolated local review database. No external messages or provider events sent.

## Speed

No database queries or backend changes; agenda and month use the existing paginated array. No extra queries, network requests, cache, queue or index needs.

## Questions and gaps

Owner visual review and hosted CI remain. No deployment, workflow or lockfile change. No local production Docker stack change.

## 24 December follow-up: revised actual screens

Owner review prompted larger, more legible architecture elements, a flush attached tab edge and four production-profile infrastructure tiles. Provider identifiers use the authorized official Slack asset and distinct functional vector artwork otherwise; no preview is presented as a live connection.

Inbox now uses shorter contact rows and separate incoming/outgoing speech bubbles with the source timestamp inside each. The agenda reads its next five open occurrences independently of the filtered task list; a bounded month aggregate is scoped to the signed-in membership. Month arrows and date links navigate the existing authorized calendar. Google Calendar presents actual disabled, configuration, disconnected and connected states; outbound task sharing remains explicit and requires configuration and consent.

Local run: 848 tests, 824 passed, 24 skipped, 19,132 assertions; PHPStan result passed, errors 0; Pint result passed; 0 module refs; TOTAL {} CSS token audit; frontend format and lint passed; TypeScript exit zero; eight source regression tests passed; client and SSR bundles built. Fresh synthetic SQLite migration and seed completed. No migration added or owner database modified; PostgreSQL audit is not claimed locally.

Actual browser: EN light and FR dark, 1586, 1180 and 390 widths for all three pages (18 screenshots); no horizontal overflow or page errors. Month navigation and day link passed; a separate real synthetic Inbox thread showed incoming and outgoing bubbles. The meeting and task details are synthetic, not production data.

Remaining: hosted CI for this revision, owner screen review, eligible Google OAuth configuration before provider testing, no deployment.

## 24 December follow-up: dimensional storage artwork

The owner's marked Data & files panel now uses four locally authored, dimensional SVG illustrations (database cylinder, cache server stack, document folder and cloud objects). They retain the existing tile footprint, labels, colours of the surrounding UI, status copy and layout. The illustrations are functional artwork, not claimed provider logos. No remote assets or dependencies were added.

The four source guards pass (including a new local-artwork guard); whole-repository frontend check reports all files formatted and no lint warnings or errors; CSS token audit reports TOTAL {}. Each SVG was independently rendered and inspected as artwork. This session's fresh cloud computer does not have PHP/Composer or an executable Chromium binary: a new full-app browser screenshot and PHP gates were not run locally. Hosted CI is required before acceptance. No data, migration, workflow, lockfile or deployment changes.
