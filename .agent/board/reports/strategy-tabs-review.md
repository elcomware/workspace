# Strategy tabs · owner-approved content and shared resize handle

## What I did

- Reworked seven existing Strategy tab contents against the owner-approved raster concepts: map and its actual directed relationships, objectives with key-result inspector, KPI library and genuine source/reading inspector, initiatives with linked project and editable register, annual actual/target matrix, stakeholder commitments and engagement inspector, and quarterly review agenda, decisions and actions.
- Kept the existing Strategy page, Overview, breadcrumb, plan selector, route tabs, permission checks, form submissions, data sources and data values. Raster content is illustrative, not a data source. The new layout and associated CSS are module scoped; tints and components come from the design system.
- Added the shared compact three-dot ResizeGrip to SplitPane and PreviewFrame (horizontal and vertical). Original separator size targets, keyboard behavior, pointer handling, reset, stacking and persistence are retained. This changes every consumer of those shared controls, not unrelated reorder handles or sliders.
- Added missing EN/FR Strategy catalogue keys and regenerated both dictionaries. Added source regression tests covering the existing shell, shared grip, review actions and annual null-versus-zero semantics.

Owner review revisions, 24 December:

- Annual: compact one-row heading and two shared dropdowns; no redundant description or row of unit buttons. Actual 15 indicators retained, with stronger quarterly hierarchy, progress meters and semantic icon marks.
- Objectives: removed the false tinted toolbar gap, retained real filters, column selection and CSV, compacted the selected-objective inspector and real check-in sparklines with dated point tooltips.
- Map: rounded orthogonal, stronger neutral connectors routed from measured node positions, clear outer bypass, pastel lanes and compact cards. Real edges are never synthesized.
- KPI: status and measurement dropdowns, actual/target/threshold band, real source, recording and history. Shared Chart has an opt-in line and dashed reference variant; area and bar defaults remain unchanged. The numerical axis includes true negative, zero and positive readings and the real target.
- Initiatives: colored perspective icons, linked Delivery project details, compact metrics, budget and edit form. Actual Delivery status and progress override illustrative mockup values.
- Stakeholders and reviews: compact registers, clearer selected detail and semantic cards, actual commitment and reading data; review action fields retain original workflows and accessible labels.

## Checks

| Check                        | Command                                                                                        | Real output                                                                                                 |
| ---------------------------- | ---------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Whole frontend lint / format | `npm run check`                                                                                | All 1196 files correctly formatted; no warnings or lint errors in 496 files.                                |
| TypeScript                   | `npm run types:check`                                                                          | Exit 0, no diagnostics.                                                                                     |
| Build                        | `npm run build:ssr`                                                                            | Client and SSR builds completed.                                                                            |
| Source guards                | `node --test scripts/agent/{direction-layout,strategy-tabs-review,chart-line-domain}.test.mjs` | 12 passed; 0 failed.                                                                                        |
| Token audit                  | `python3 scripts/agent/tokenize.py` on changed CSS                                             | `TOTAL {} dry run`                                                                                          |
| Module isolation             | `php scripts/agent/xmod.php`                                                                   | `0 refs`                                                                                                    |
| Translation catalogue        | `php scripts/agent/build-translation-catalogues.php --check`                                   | en 5537, fr 5537; Translation catalogues are consistent.                                                    |
| Media health                 | `php artisan media:doctor`                                                                     | Media storage is healthy; 0 missing files, broken links or public leaks.                                    |
| Fresh synthetic install      | `php artisan migrate --seed --force`                                                           | Completed on a new isolated SQLite file. No production or owner database used.                              |
| Pest / PHPStan / Pint        | Full hosted checks required                                                                    | Not run in this local runtime: installed locked production dependencies only for the actual browser review. |
| PostgreSQL / index audit     | Full hosted checks required                                                                    | Not claimed from SQLite.                                                                                    |

## Screenshots

Actual seeded application, fresh isolated runtime: 21 views, seven at 1586px English light, seven at 390px English light, seven at 390px French dark. All 21 had zero viewport overflow; zero browser page errors. Verified 4 Finance rows with the unit dropdown, keyboard opening and selecting 2027, 10 actual directed map paths and Manage links dialog, Objectives search narrowed to 1 matching row, KPI status dropdown selected Off track, and verified language/theme state before each French dark capture. Captures show actual seeded records including the reference-selected retention KPI, Environment stakeholder and completed Q3 review on desktop. Full screenshots and test results delivered separately. The original shared grip interaction and alternate views were exercised in the previous commit; no grip code changed here.

## Self-review against the guide

The seven tab contents use compact real register/inspector or matrix/map structures. All controls are existing design-system pieces, with no copied raster assets or mock data. The actual values, record counts, current selection, and exact business unit and project state can legitimately differ from the generated references. Original CSV/columns actions are retained. Desktop register and inspector proportions were compared with all seven approved rasters. Chiselled chrome and actual records mean this is close structural fidelity, not a literal screenshot replacement. Overview and the overall shell are outside this slice and untouched. Further visual adjustments may follow the owner's actual screen review.

## Data

No migrations, seeder source changes or production writes. Fresh isolated demo SQLite only, with local language/theme preference changed during browser testing.

## Speed

No backend or database query, cache, queue, index or route changes. UI-only tab layouts and shared grip; no added dependencies. Existing data and browser rendering retained.

## Questions and gaps

Hosted CI and owner review remain before merging. No deployment, workflow, lockfile, production-review-branch or main changes.
