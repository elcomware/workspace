# M4 — Exact fixed-asset register paging

## What I did

Replaced organization-wide depreciation loading and unbounded register rendering with entity-scoped totals, filtered server pages (maximum 50), stable sort and literal search. PostgreSQL returns exact decimal totals, bounded rows and recorded depreciation in one statement snapshot. Linked depreciation requires posted journal, exact entity/currency and corresponding fiscal period; inconsistent records withhold amounts. Monthly estimate is cost divided by useful life, not a posted depreciation calculation. CSV explicitly exports only the current page and trusted canonical decimals retain signs.

## Checks

- Red: existing register route did not provide paginated state.
- SQLite: five tests, 102 assertions passed, one exact PostgreSQL precision test skipped.
- PostgreSQL 17: six tests, 107 assertions passed. Actual 25, 500 and 10,000 synthetic records, query budget, clamped final page, literal search, exact large signed decimals, entity isolation, void/mismatched period and currency rejection, permission and unchanged records.
- Actual authenticated PostgreSQL browser: EN1440 light and FR390 dark; actual second page and current-page CSV downloaded and content checked, no overflow or browser errors. Inspected screenshots.
- Source PHPStan zero errors; TypeScript, Pint and actual Vite build passed. Independent reviewer approved corrected linked scope and CSV safety.
- Hosted CI pending.

## Screenshots

Actual synthetic register summary and page two in English desktop and French dark mobile.

## Self-review against guide

No real asset or depreciation posting. No invented accounting schedule. Totals remain whole entity when filtered and page exports clearly labelled.

## Data and speed

No schema change. PostgreSQL exact single snapshot, page capped 50, no per-row query. SQLite is a development fallback; NUMERIC affinity can round stored values and its streamed reads are not the same production snapshot. Further end-to-end staging performance remains open.
