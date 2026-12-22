# M4 · Reuse authorized billing data in Finance reports

## What I did

Finance dashboard billing previously loaded invoice documents and associated lines, allocations, payments and read-only evidence once for authorized screen data and a second time for the posting projection. Reuse the already-authorized list, before adding client display names. The projection builds a fresh explicit set of base fields and does not forward protected evidence. No change to amount calculations, posting actions, permission policy or invoice/payment creation paths.

Extend the guarded read-only measurement script to admit the four actual reports subviews (health, projects, ratios, postings) and print only resolved section/view plus aggregate query/performance data. No raw bindings or records are logged.

## Checks

- Red: regression found two full invoice reads where one expected.
- SQLite: 7 tests, 5 passed, 2 PostgreSQL-only expected skips, 153 assertions. Isolated PostgreSQL: 7 tests, 225 assertions. Explicitly compare authorized invoice fields and complete posting results against the prior separate-read calculation for manager and viewer, including frozen evidence and payment projection. One full invoice, line, allocation and payment query each.
- Actual seeded PostgreSQL read-only probe with the prior and current exact FinanceDashboardData source, same isolated database, verified resolved section and report view. All 10 real Finance sections and four report views returned HTTP 200 both times. Four report subviews each reduced 52 to 46 queries (6 fewer, 11.5%). Other sections unchanged: Overview 34, Banking 28, Invoices 38, Journals 37, Ledger 26, Trial balance 27, Chart 33, Assets 25, Periods 28, Reports/Income 23. Still above the 30-query target for some views. These are cold local measurements, not production latency.
- PHPStan, Pint and frontend formatting passed locally; exact hosted CI and independent review required.

## Screenshots

No visible change. Exact output comparison and actual Finance application HTTP kernel verify the read contract. Prior report's invalid section aliases are clarified separately; all ten verified resolved sections now recorded.

## Data

No migrations, seed modifications, statutory claims or production records. Existing synthetic stored evidence fixtures test read permissions, not the issue/settlement actions.

## Speed

Remove a repeated full billing read while preserving the separate lightweight posting entry-ID lookup and existing output. No new cache or index.

## Questions and gaps

Further reducing report queries, data volume, warm-cache and staging measurements remain open. Both protected evidence redaction and legacy posting parity are explicitly verified; this is not a claim of full Finance performance or production readiness.
