## What I did

Localized the Delivery Portfolio heading, project action, tabs, toolbar controls, visible known stages and decisions, and labels generated from saved-view query tokens. The underlying query, local saved-view URLs, authored records, identifiers, CSV filename/header and cell values remain unchanged.

- Modules/Delivery/resources/js/Components/home/Portfolio.tsx: display-only known values, existing teal KPI and real Active scope retained. The same toolbar now sits directly above the list, as it already does on the other layouts. This removes the verified phone pointer overlap with the register search.
- Modules/Delivery/resources/js/Components/home/PortfolioToolbar.tsx: translated labels and accessible control names, stable option IDs, and localized labels for recognized saved-view filter/layout/stage tokens only.
- Separate fr-keys.json: 14 additive keys. Existing translations, including Active → Actifs and Stage → Phase, are not overwritten. The French default option reads Toutes les phases.

## Checks

| Check                     | Command                                                    | Real final output line                                                                                               |
| ------------------------- | ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Delivery base             | GitHub 46ff87dc blob verification                          | Portfolio c4d0a0de; Toolbar 70f5f872; French catalog 4e8d7675 matched isolated inputs                                |
| Whole frontend            | npm run check                                              | All 729 files correctly formatted; no warnings or lint errors in 404 files                                           |
| Types                     | npm run types:check after build generated Wayfinder routes | Exit 0                                                                                                               |
| Client and SSR            | npm run build:ssr                                          | Exit 0                                                                                                               |
| Existing Delivery feature | ProjectSetupTest on SQLite memory                          | 1 passed, 78 assertions                                                                                              |
| Chromium phone            | Actual EN/FR dark 390, emulated touch                      | activeFilter:true, stageCanonical:true, completeTonePreserved:true, savedControls:true, tabCanonical:true, errors:[] |

A touch tap now opens Stage/Phase and selects Complete/Terminé; the URL still uses stage=Complete. The Active shortcut excludes the completed synthetic project and the completed stage retains its good tone. Save view retains raw filter/layout/stage query IDs and Timeline/Workload still navigate through the original IDs.

## Screenshots

workspace-resume-evidence/t15-delivery-portfolio-fr/index.html: EN and FR dark phone portfolio and Stage touch menu. Independent baseline: workspace-resume-evidence/workspace-route-audit/delivery-portfolio-fr390.png.

## Self-review against the guide

Only the scoped heading and toolbar/enum layer were localized. Shared Record Finder and Combobox search wording, table export-coupled headers, and timeline/health/wizard labels retain legacy text. The toolbar keeps its existing horizontal swipe on phone, now without the register-search overlap. The older isolated shell is not represented as a whole exact 46ff87dc checkout.

## Data

No migrations, seeders or real records. The copied synthetic SQLite fixture includes one completed demo project for proving Active and Stage; saved views were exercised in throwaway browser storage.

## Speed

No new reads, writes, queries, indexes, queues or caches in the app.

## Questions and gaps

Desktop and the wider Delivery translation backlog remain separate verification; this slice was visually checked on both requested phone locales.
