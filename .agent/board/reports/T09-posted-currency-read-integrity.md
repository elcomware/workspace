# T09 · Posted-currency read integrity

## What I did

- Blocked combined balances when posted records in the selected entity, account or effective period use a different currency. Ledger and trial-balance CSV endpoints return an error rather than an attachment. Ledger dates are checked for actual calendar validity and order before opening balances are read.
- Kept the existing Finance navigation and valid scope controls. Ledger account and date changes, trial-balance cutoffs and entity selection can recover a clean report. Blocked reports have no aggregate table, CSV or Print action.
- Added a same-entity Journals fallback that keeps the affected account if present and does not exclude opening history. Journal rows and entry details retain the exact recorded amount and its original currency. The active account scope persists during journal table queries.
- Applied the integrity check to the affected overview, banking, account chart, ledger and trial balance. Chart account information remains accessible when only later entries prevent a balance check for deactivation. Legacy activity summaries and the posted income-statement view are unchanged.

## Checks

| Check                                   | Command or evidence                                                                                | Real final result                                                                                        |
| --------------------------------------- | -------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| T09 isolated SQLite cases               | Pest `ReportCurrencyIntegrityTest.php`                                                             | `Tests: 2 passed (194 assertions)`                                                                       |
| Focused PostgreSQL Finance cases        | Pest `ReportCurrencyIntegrityTest.php` and `ManagementBalanceSheetTest.php` on fresh PostgreSQL 17 | `Tests: 5 passed (234 assertions)`; combined targeted validation, not a claim that T04b ships in T09.    |
| Whole-repository TypeScript             | `npm run types:check -- --incremental false`                                                       | Exit `0`.                                                                                                |
| Changed UI format and lint              | Vite+ `vp check` on the eight touched UI files                                                     | `All 8 files are correctly formatted`; `Found no warnings or lint errors in 7 files`.                    |
| Scoped CSS token audit                  | `python3 scripts/agent/tokenize.py` on currency notice CSS                                         | `TOTAL {} dry run`                                                                                       |
| Client and server-rendering build       | `npm run build:ssr`                                                                                | Both builds completed. Final server build: `✓ built in 2.69s`; exit `0`.                                 |
| Local Chromium, authenticated and HTTP  | Isolated `run-finance-currency-browser.sh` plus browser QA script                                  | `PASS French dark at 390/320px, exact scope and no horizontal overflow or uncaught UI errors`; exit `0`. |
| Exact hosted PR run and whole PHP suite | Review branch CI                                                                                   | Not asserted here; see the exact PR check attached to the reviewed commit.                               |

The actual browser run blocked all five views with XOF scope and the original USD offender and showed no totals or export/print controls. Changing the Ledger account, Trial Balance date or real entity brought back a clean report. The source journal row and detail displayed the full original USD 1,234,567,890,123,456.1234. Direct blocked ledger and trial-balance CSVs returned HTTP 409 without attachments; the safe ledger CSV returned 200 with an attachment. Inverted and impossible ledger date ranges returned HTTP 422 without amounts and left an editable date form in the browser.

## Screenshots

Captured and visually inspected desktop at 1440 px and French dark at 390/320 px on the actual local app. Evidence retained with the review: `currency-report-ledger-blocked-1440.png`, `currency-report-original-usd-journal-1440.png`, `currency-report-ledger-clean-account-1440.png`, `currency-report-trial-balance-clean-date-1440.png`, `currency-report-ledger-fr-dark-390.png`, `currency-report-ledger-fr-dark-320.png`, `currency-report-ledger-invalid-fr-dark-320.png` and the remaining per-section blockers. The full run is recorded in `finance-currency-browser-qa.log`. Nothing was uploaded externally for testing.

## Self-review against the guide

The warning states why amounts are unavailable and provides one source-entry action. Entity, date, account and stored currencies are explicit. It does not offer a conversion, override, or placeholder balance. Existing shared controls and panel styles remain; a blocked date/currency state never exposes subtotal rows or export actions. Existing explicit finance access rules remain unchanged.

## Data

No migrations, seed changes, real account activity, or writes to the owner database. The Chromium rehearsal used a fresh PostgreSQL 17 schema with 95 migrations, synthetic seed plus one legacy USD posting and a separate clean entity. The temporary cluster, document root and rehearsal storage were removed afterwards.

## Speed

No indexes added, no cache or queue work. Currency checks use the existing scoped journal data before grouping compatible amounts or streaming any CSV rows. The browser receives report issues and editable filters in the existing page response. No independent query-count or load benchmark is claimed for this slice.

## Questions and gaps

- Original journal values remain inspectable. Raw amount sorting can still place nominal values from different currencies next to each other; sorting by currency then amount is a separate usability follow-up.
- Bank statement transaction records remain distinct from posted ledger balances. Separating statement activity into a still-available register during aggregate suppression is a follow-up.
- This change does not convert amounts, repair historical entries, reconcile statements or establish financial reporting compliance.
