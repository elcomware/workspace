# Strategy tabs · owner-approved content and shared resize handle

## What I did

- Reworked seven existing Strategy tab contents against the owner-approved raster concepts: map and its actual directed relationships, objectives with key-result inspector, KPI library and genuine source/reading inspector, initiatives with linked project and editable register, annual actual/target matrix, stakeholder commitments and engagement inspector, and quarterly review agenda, decisions and actions.
- Kept the existing Strategy page, Overview, breadcrumb, plan selector, route tabs, permission checks, form submissions, data sources and data values. Raster content is illustrative, not a data source. The new layout and associated CSS are module scoped; tints and components come from the design system.
- Added the shared compact three-dot ResizeGrip to SplitPane and PreviewFrame (horizontal and vertical). Original separator size targets, keyboard behavior, pointer handling, reset, stacking and persistence are retained. This changes every consumer of those shared controls, not unrelated reorder handles or sliders.
- Added missing EN/FR Strategy catalogue keys and regenerated both dictionaries. Added source regression tests covering the existing shell, shared grip, review actions and annual null-versus-zero semantics.

## Checks

| Check                        | Command                                                                      | Real output                                                                                                 |
| ---------------------------- | ---------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Whole frontend lint / format | `npm run check`                                                              | All 1193 files correctly formatted; no warnings or lint errors in 494 files.                                |
| TypeScript                   | `npm run types:check`                                                        | Exit 0, no diagnostics.                                                                                     |
| Build                        | `npm run build:ssr`                                                          | Client and SSR builds completed.                                                                            |
| Source guards                | `node --test scripts/agent/{direction-layout,strategy-tabs-review}.test.mjs` | 8 passed; 0 failed.                                                                                         |
| Token audit                  | `python3 scripts/agent/tokenize.py` on changed CSS                           | `TOTAL {} dry run`                                                                                          |
| Module isolation             | `php scripts/agent/xmod.php`                                                 | `0 refs`                                                                                                    |
| Translation catalogue        | `php scripts/agent/build-translation-catalogues.php --check`                 | en 5537, fr 5537; Translation catalogues are consistent.                                                    |
| Media health                 | `php artisan media:doctor`                                                   | Media storage is healthy; 0 missing files, broken links or public leaks.                                    |
| Fresh synthetic install      | `php artisan migrate --seed --force`                                         | Completed on a new isolated SQLite file. No production or owner database used.                              |
| Pest / PHPStan / Pint        | Full hosted checks required                                                  | Not run in this local runtime: installed locked production dependencies only for the actual browser review. |
| PostgreSQL / index audit     | Full hosted checks required                                                  | Not claimed from SQLite.                                                                                    |

## Screenshots

Actual seeded application, fresh synthetic local environment, rendered after final refinements: 15 views (8 English desktop at 1586 and 7 French dark mobile at 390), zero horizontal viewport overflow and zero browser page errors. Browser exercised initiative Timeline and Value vs effort, objectives Alignment tree, KPI Driver tree, stakeholder Power and interest, annual unit/year filters, review schedule modal open/cancel, and map manage links dialog. Real initiative separator keyboard values 54 to 56, pointer drag to 59, double-click reset to 54. Evidence pack delivered separately. No real record was changed; illustrative seeded content remains intact.

## Self-review against the guide

The seven tab contents use compact real register/inspector or matrix/map structures. All controls are existing design-system pieces, with no copied raster assets or mock data. The actual values and the current exact business unit and project state can legitimately differ from the generated references. Overview and the overall shell are outside this slice and untouched. Further visual adjustments may follow the owner's actual screen review.

## Data

No migrations, seeder source changes or production writes. Fresh isolated demo SQLite only, with local language/theme preference changed during browser testing.

## Speed

No backend or database query, cache, queue, index or route changes. UI-only tab layouts and shared grip; no added dependencies. Existing data and browser rendering retained.

## Questions and gaps

Hosted CI and owner review remain before merging. No deployment, workflow, lockfile, production-review-branch or main changes.
