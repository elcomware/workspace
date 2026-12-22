# T04b · Management balance sheet

## What I did

Added a posted-books balance sheet to the existing Finance Reports tab. Choose an entity and an as-at date to compare exact balances with the same date one year earlier. Assets, liabilities, equity and the result not yet transferred remain separate. Current and prior account values link to their own cumulative ledgers. An inactive account remains visible when it has historical movements.

The report shows the asset-to-liability-and-equity difference and explicitly flags unclassified postings, including a zero-net unclassified account with activity. It does not infer a transfer, classify unknown accounts by guess or silently combine currencies. A mixed-currency report keeps the date form and links to the original journals instead of returning amounts or CSV. Income and the adjacent legacy report tabs remain available.

## Checks

- Targeted service and HTTP tests: PostgreSQL 17, 5 passed (109 assertions); SQLite, 4 passed and 1 PostgreSQL-only precision test skipped (106 assertions).
- Changed UI: Vite+ reported 4 formatted files, no lint warnings or errors in 3 code files. TypeScript exit 0, CSS token audit `TOTAL {} dry run`, and `git diff --check` clean.
- Client and server bundle build: `npm run build:ssr` exit 0.
- Direct JSON and CSV covered exact entity and date, an original-currency mismatch (409 with no attachment), and an invalid civil date (422). The CSV carried the same exact decimal values and dates as the report.
- Actual Chromium on the final app build: exit 0 against a fresh PostgreSQL 17 schema. Verified exact current/prior/variance amounts, draft exclusion, inactive contra-assets, scoped ledger navigation, transfer without double-counting, the zero-net unclassified warning and blocked report states. French dark at 390/320 px: exact long figures stayed on a single line with no viewport overflow or uncaught browser errors.
- See the review branch for the exact hosted CI checks; this report does not substitute for that gate.

## Screenshots

Captured and inspected the actual local app using synthetic posted data: `balance-sheet-clean-1440.png`, `balance-sheet-needs-review-1440.png`, `balance-sheet-mixed-currency-1440.png`, `balance-sheet-fr-dark-390.png` and `balance-sheet-fr-dark-320.png`. The full run is in `finance-balance-browser-qa.log`. Nothing was uploaded externally for testing.

## Self-review against the guide

Reuses the Finance report shell and compact report table patterns. No large number cards, duplicate navigation or example totals. The date and currency are visible, amounts and references remain real, and unavailable reports do not offer an export. Short help explains the comparison and the limits of a management report.

## Data

No migration, new seed fixtures, or changes to the owner database. The report reads scoped posted balances and retains original journal entries. The isolated browser harness used ephemeral PostgreSQL 17 and synthetic postings, including an extreme exact decimal and a simulated legacy currency mismatch. Temporary database, document root and synthetic storage were removed.

## Speed

No new index, cache or background queue. The balance tab fetches the selected report only, with cancellation on a date or entity change. The existing report shell still loads legacy billing data for adjacent tabs. No independent production-scale performance benchmark is claimed.

## Questions and gaps

- Management only, not a statutory report, consolidated statement, or currency conversion.
- Classification follows the stored account classes and categories. This report does not repair legacy records, close accounts, or infer transfers.
