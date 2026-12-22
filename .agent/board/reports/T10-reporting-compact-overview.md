## What I did

Placed a compact portfolio metric stack beside the existing billing chart, aligned at the top. Viewers without the financial permission see the existing sales pipeline chart in that position, once only, with no payment figure or billing chart. Phones keep the familiar vertical reading order.

- Modules/Reporting/resources/js/Pages/reporting/index.tsx: local-only rearrangement and bilingual labels for results, chart legend and controls. Kept filters, destinations, amounts, permission gates and the stable CSV output.
- Modules/Reporting/resources/css/reports.css: bounded desktop summary, compact mobile axis captions and print exclusion for the metric stack, which was previously outside the print area.
- Locale map: additive strings only. Reporting uses the contextual Active project → Actif for a single project row, leaves the global Active → Actifs unchanged, and uses Dashboard’s shared Completion → Avancement.

## Checks

| Check                        | Command                                                                            | Real final output line                                                         |
| ---------------------------- | ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| Baseline                     | GitHub d955eb06 file blobs vs isolated e0d7ec0                                     | Reporting component, CSS, controller and portfolio service blobs identical     |
| Whole frontend               | npm run check                                                                      | All 729 files are correctly formatted; no warnings or lint errors in 404 files |
| Types                        | npm run types:check                                                                | Exit 0                                                                         |
| Client and SSR               | npm run build:ssr                                                                  | Exit 0                                                                         |
| Existing reporting contracts | IntegrationsAndReportingTest and CompanyReportingQuotedWorkTest on isolated SQLite | 3 passed, 77 assertions                                                        |
| Actual Chromium              | EN1440 light and FR390 dark before/after on the repository demo fixture            | Same totals, selected month figures and CSV headers; errors:[]                 |
| Finance permission           | Actual Chromium ordinary People role                                               | financeHidden:true, pipelineFallback:true                                      |

No invoice, receipt, CSV or report aggregation formula was changed. Chromium checked desktop top alignment, mobile stacking, no document overflow, month selection and reset, and chart visibility in print media. This is not new PDF export proof.

## Screenshots

workspace-resume-evidence/t10-reporting-compact/index.html: actual English desktop and French dark phone before/after. The baseline app shell comes from isolated e0d7ec0, with exact Reporting base blobs verified against d955eb06.

## Self-review against the guide

Retains warm/dark surfaces and existing chart colors. The inherited chart selectors are unchanged and no shared chart or shell component was edited. Phone axes show endpoint captions while every month remains selectable with its accessible label. French phone proof shows Actif on the individual project row and Avancement under Completion. Legacy display/business currency scope is unchanged.

## Data

The existing demo was seeded only in a disposable synthetic SQLite file. No migrations, seeders or real records changed; nothing ran against elcomware or elcomware_freshcheck.

## Speed

No new data loads, calculations, queries, indexes, queues or caches.

## Questions and gaps

Only EN1440 light and FR390 dark were exercised. Whole-current-main integration and hosted CI remain with root; the Reporting source blobs, not the entire isolated shell, were verified identical.
