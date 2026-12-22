## What I did

Fetch the legacy billing book only for Financial health, Project returns, Ratios and Postings. The authoritative management income statement, balance sheet and posted cash movements use their existing scoped endpoints without serializing unused billing data. Server-canonical report selection keeps duplicate and malformed query parameters aligned with rendered data; real navigation reloads the scoped props, preserving entity, dates and history. No report formulas, exports or access rules changed.

## Checks

- Scoped SQLite FinancePagesTest: 1 test, 251 assertions, verifying the seven report views, default, unknown, duplicate/array parameters, no invoice or journal-lines queries for authoritative shells and unchanged legacy data.
- Actual PostgreSQL seeded Chromium: default, income, balance, cash and unknown contain no billing book, four legacy views load billing; duplicate/array view selects income; real desktop switches, date/entity retention, Back/Forward, phone report selector and no horizontal overflow or page errors.
- npm types:check and build:ssr success; scoped formatting/Pint clean.

## Screenshots

Actual synthetic browser capture: report-shell-actual-390.png. Replay and output: report-shell-qa.cjs and report-shell-qa.log.

## Self-review against the guide

Existing layout, compact selector and reports are unchanged. A shared server view value is authoritative; browser history uses Inertia full visits and avoids reusing stale legacy props.

## Data

No migrations, writes, real financial data, postings, formulas or export changes. Isolated synthetic PostgreSQL and SQLite only.

## Speed

Independent synthetic 426-posting SQLite measurement before canonical view addition: authoritative shell 31 to 4 SQL queries; billing payload 164,708 to 540 bytes including shared data. Legacy query count and billing payload are unchanged. The canonical report view adds only a short string. Real seeded PostgreSQL response data was 23–26 bytes for authoritative shells versus 11.6 KB legacy.

## Questions and gaps

Hosted exact branch gate and independent review still required. These are shell request improvements, not a general production load test.
