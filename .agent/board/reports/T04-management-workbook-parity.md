# T04 · Native workbook parity for income and cash movements

## What I did

Added native XLSX downloads to the existing management income statement and posted cash-account movements views, alongside existing CSV and print/PDF actions. Both exports reuse the exact authorized report and date/entity scope; no accounting calculations, posting, rate, schema or classification changed. The cash scope remains non-statutory. The workbook writer accepts only three fixed worksheet labels and preserves all decimal places as literal text; existing CSV formula neutralization is unchanged. Downloads are private, no-store and removed after send; unsupported workbook support returns a clear unavailable response.

## Checks and evidence

- PostgreSQL 17 red: both new XLSX endpoints returned 404. Final four-suite run: 14 tests, 338 assertions passed; SQLite: 12 passed, two PostgreSQL-specific skips, 321 assertions. Includes unchanged balance workbook; rejected ordinary member and foreign entity, malformed/range date, mixed currency, and exact 1,234,567,890,123,456.1235 synthetic amount in both new worksheets.
- Scoped Pint/PHPStan and TypeScript, frontend build and SSR passed.
- Actual Chromium EN1440 and FR390 downloaded both books from the authorized report UI, kept CSV present, opened translated precision help by keyboard and dismissed it with Escape. No off-origin request, Finance mutation, JS error or document overflow was observed. Synthetic data only.
- Independently parsed all four downloaded XLSX files using openpyxl 3.1.5. Every row matched the same selected report JSON; all nonempty cells were literal strings, no formulas or external links. Both worksheet labels and report scopes matched.

## Self-review, data and speed

Existing report permissions and error statuses remain. Exact original user-controlled names are safe inline text, not formula cells. Original CSV behavior is unchanged. Existing workbook limits (25,000 rows and 8 MB cell text) remain; this does not implement a general background export queue.

## Questions and gaps

This is not statutory classified cash flow, consolidation, or an accountant-approved filing. It does not certify PHP workbook extensions, backups, or release deployment in production.
