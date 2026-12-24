## What I did

Refined the two screens raised during the owner's joint visual review. This slice is stacked on the accepted Direction layout reference in #361, not a deployment.

- Dashboard: compact 2×2 real KPI tiles and six preview rows of the existing priority queue; Strategy and priorities aligned with a paired Portfolio/Delivery work row. Project and portfolio charts use the shared attached tab frame, while priority controls remain filters.
- Document Studio: top-level Compose/Library/Letterheads/Templates and nested Details/Write/Preview use the same shared attached tab frame. Content, existing workflow actions and form state remain inside the active panel.
- DESIGN.md records the approved rule for true tabs: the active label and panel form one visual unit, and cards and forms belong in that panel.

## Checks

| Check         | Command                                                                                                                           | Real final output                                                                                                                                                               |
| ------------- | --------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pest          | `vendor/bin/pest --parallel`                                                                                                      | Initial isolated test storage lacked Blade cache path. Rerun: `{"tool":"pest","result":"passed","tests":848,"passed":824,"assertions":19083,"duration_ms":65797,"skipped":24}`. |
| TypeScript    | `npm run types:check`                                                                                                             | No TypeScript diagnostics.                                                                                                                                                      |
| PHPStan       | `vendor/bin/phpstan analyse --memory-limit=2G`                                                                                    | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                               |
| Pint          | `vendor/bin/pint --test`                                                                                                          | `{"tool":"pint","result":"passed"}`                                                                                                                                             |
| Frontend      | `npm run check`                                                                                                                   | All 1182 files correctly formatted; no warnings or lint errors in 492 files.                                                                                                    |
| Modules       | `php scripts/agent/xmod.php`                                                                                                      | `0 refs`                                                                                                                                                                        |
| Tokens        | `python3 scripts/agent/tokenize.py Modules/Documents/resources/css/document-studio.css resources/css/design-system/dashboard.css` | `TOTAL {} dry run`                                                                                                                                                              |
| Media         | `php artisan media:doctor`                                                                                                        | Media storage healthy in isolated review.                                                                                                                                       |
| Fresh install | Scratch SQLite migration and demo seed                                                                                            | Completed; actual populated browser review. PostgreSQL CI remains required.                                                                                                     |
| Owner DB      | Not run                                                                                                                           | No database changes; never touched the owner's database.                                                                                                                        |
| Index audit   | PostgreSQL                                                                                                                        | Not run locally; hosted gate required.                                                                                                                                          |
| Source guards | `node --test scripts/agent/dashboard-paired-layout.test.mjs scripts/agent/document-studio-tabs.test.mjs`                          | 5 passed, 0 failed.                                                                                                                                                             |
| Build         | `npm run build:ssr`                                                                                                               | Client and SSR built successfully.                                                                                                                                              |

## Screenshots

Owner received actual English light Dashboard and Document Studio screenshots from synthetic seeded app at 1586px. English light and French dark at 1440, 1180, 390px also reviewed for both screens; no page errors or viewport overflow. The lower Dashboard pair starts at y=616.3 and both panels are 399.9px tall at 1586px. Verified keyboard switching of four Dashboard chart views, six-row priority expansion and collapse, Strategy route tabs and browser Back, Document Studio nested/outer tabs and unsaved draft retention. These are actual browser renders, not mockups.

## Self-review against the guide

Existing document selectors, data and workflow actions are unchanged. Some seeded record titles and statuses remain English in French because they are stored record data or pre-existing labels; outside the requested layout correction. True tabs remain keyboard-accessible. Existing mobile tabs wrap inside the shared container. No new colour literals, cross-module imports or dependency changes.

## Data

No migrations, seed changes or production writes. Tests and browser review use isolated synthetic data.

## Speed

No database or query changes; shared charts and existing state retained. No new network request or data fetch introduced by the layout. No additional index, cache or queue.

## Questions and gaps

Hosted CI must be green on the exact draft branch. Owner still reviewing screen-by-screen. No deployment, merge, workflow or lockfile change.
