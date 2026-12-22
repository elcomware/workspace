## What I did

Added a browser **Print / Save as PDF** action to the posted management income statement,
management balance sheet and posted cash movements. The browser prints the same ready report
snapshot, tables, exact decimal amounts and warnings. No results or source data change.

- `Modules/Finance/resources/js/Components/finance/ManagementReportPrint.tsx` provides the action
  and print-only document header: product, entity, report name, ISO currency, selected dates and
  comparison when applicable. The headers explicitly describe management/non-statutory scope.
- `IncomeStatementSection.tsx`, `ManagementBalanceSheetSection.tsx`, and
  `PostedCashMovementsSection.tsx` use that header and hide the print action when figures are
  unavailable. The CSV action keeps its existing format and label.
- `Modules/Finance/resources/css/management-report-print.css` limits paper styles to those
  three ready report views. A4 has light paper, dark text, no shell/finance navigation or controls,
  repeated table headings and rows that stay together.

## Checks

| Check                               | Command or evidence                                                     | Real final output                                                                                                                           |
| ----------------------------------- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| TypeScript                          | `tsc --noEmit --incremental false`                                      | No output; exit 0                                                                                                                           |
| Scoped VP/CSS token checks          | Four report TSX files and one print CSS file                            | `pass: Found no warnings or lint errors in 4 files`; `TOTAL {} dry run`                                                                     |
| Integrated asset build              | Combined client/SSR build                                               | Exit 0 (final print CSS rebuild)                                                                                                            |
| Actual Chromium/isolated PostgreSQL | English 1440 light and French 390 dark                                  | Income 3 pages per language, balance 6, cash 3; exact totals, final ledger row, comparison and non-statutory scope preserved; no app chrome |
| Actual tagged PDF/page rendering    | `pdfinfo`, `pdftotext`, `pdftoppm` on all six final PDFs                | `Tagged: yes`; A4; `PASS white paper at all corners of 24 A4 pages (EN light and FR dark)`                                                  |
| Mixed currency                      | Browser-loaded blocked report                                           | `PASS mixed currency: no report print or download action`                                                                                   |
| Whole-repository/backend checks     | Hosted CI, full Pest/PHPStan/Pint, media doctor, migrations/index audit | Not run by this lane; print-only source change                                                                                              |

Initial real renders exposed dark-page margins and a retained Finance heading; the scoped
print-only fix was rebuilt and all six outputs regenerated without an injected stylesheet.
Poppler emitted Type 3 bounding-box warnings on some glyphs, but all pages rendered and
representative numeric/heading glyphs were visually checked and extracted intact.

## Screenshots

Final synthetic proof comprises all six PDFs, a contact sheet of all 24 actual paper-page
renders (`all-final-a4-pages.png`), and full-sized sample pages for English income, French cash,
and a French balance continuation page. Stored under the finance management report print
evidence folder. The browser print action was verified; no physical printer was used.

## Self-review against the guide

Used shared Button and existing statement tables. The on-screen report, route/date filters and CSV
are unchanged. Paper styles are scoped to these reports, not the workspace shell or other print
surfaces.

## Data

No migrations, changes to accounting data or owner environment. The browser proof uses a
disposable PostgreSQL 17 fixture with synthetic posted rows; no mail or external service.

## Speed

No new queries, indexes, queues, caches or report calculations. Printing uses the already loaded
report snapshot.

## Questions and gaps

The button opens the browser print dialog; the user chooses Save as PDF or a printer. This is
not server-rendered PDF, nor a statutory statement. CSV remains CSV and can be imported into
Excel. Native XLSX is not available without approval and testing of a maintained writer. Browser
print behavior outside Chromium and a physical printer were not independently verified.
