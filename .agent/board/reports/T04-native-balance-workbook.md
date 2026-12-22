## What I did

Added an optional native XLSX download to the existing scoped management balance sheet. The workbook contains the same actual report rows and comparable dates as CSV, preserving all decimal places as literal text. Formula-like labels are stored as inline strings, not formulas. No macros, links, external relationships, new dependencies, or records.

- Dedicated bounded OOXML writer with ZIP/XMLWriter runtime capability check, private temporary file cleanup and no-store response.
- Existing Finance read authorization, entity scope, date validation and posted currency guard remain mandatory. Missing platform support returns an explicit 503 and hides the action.
- Existing CSV and browser PDF/print unchanged; concise bilingual XLSX affordance and explanation.

## Checks

| Check          | Command                                                                | Real final output line                                                                         |
| -------------- | ---------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| SQLite         | ManagementBalanceSheetTest and ManagementWorkbookTest                  | 5 passed, 139 assertions, 1 existing PG-only skip                                              |
| PostgreSQL     | same two suites                                                        | 6 passed, 142 assertions                                                                       |
| PHPStan        | scoped controller/workbook                                             | errors: 0                                                                                      |
| TypeScript/SSR | npm run types:check && npm run build:ssr                               | exit 0, build 55736                                                                            |
| File parser    | independent openpyxl on literal test and actual downloaded spreadsheet | exact near-limit string; formula-like label type s; actual 27 rows x 13 cols, no formula cells |
| Chromium       | actual native XLSX download and localized action                       | PASS actual downloadable native XLSX, EN/FR and no JS/overflow                                 |

Repository-wide Actions pending.

## Screenshots

Private synthetic captures t04-native-xlsx-browser/balance-xlsx-en-1440.png and balance-xlsx-fr-390.png visually inspected. Actual native file in same evidence directory, independently parsed. No actual installed Excel application was tested.

## Self-review against the guide

Action wraps at phone width with existing Print/CSV controls. Amounts deliberately human-editable text, avoiding Excel's numeric precision loss. It is a one-sheet management export, not statutory filing or a generalized spreadsheet library.

## Data

No migrations, seeders or ledger changes. Synthetic fixture only, private temporary workbook and no-store attachment.

## Speed

Bounded rows and raw text size. Existing report computation reused, no new query per row. No queue or cache changes.

## Questions and gaps

Future parity for P&L and cash-flow exports, and production platform extension compatibility remain separate. Existing browser PDF is not a server-signed statutory file.

### Independent review correction

Native download helper initially marks the binary response public; the final response now explicitly restores private and no-store after construction. Regression checks both final header directives and absence of public. SQLite rerun 5 passed / 141 assertions, 1 existing PG-only skip.
