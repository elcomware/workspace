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
