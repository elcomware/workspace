## What I did

Batched the authorized Payroll dashboard's same-month preview inputs. The original calculator and dashboard use the same evaluation logic; benefits are grouped by exact employee and currency and only by the requested month, rules are loaded once, and component labels are loaded once. Existing BASE first-use behavior remains, and ordered component/rule rows are evaluated deterministically. Past vouchers, authorization, official pay run actions and raw labels are unchanged.

## Checks

- Red actual SQLite budget: 3/23/103 synthetic contracts with benefits and rules, 23/143/623 SQL queries (measured via query log).
- Green same test shape: 11/11/11 queries, unchanged actual 103 preview totals; explicit separate mixed-currency and date-inclusive rule/benefit assertions and equality to per-contract calculator.
- SQLite and PostgreSQL each passed 5 tests / 298 assertions (batch regression, existing math and scoped private payroll tests); PHPStan zero; scoped Pint passed. PostgreSQL additionally asserts a period end date benefit and exact matching scope. Existing SQLite date behavior is preserved, not changed in this optimization.
- Real fresh isolated PostgreSQL Chromium FR dark 1440/390/320: payroll register, raw CSV, existing voucher detail, custom/reserved labels and draft editor remained usable. No voucher action submitted.

## Screenshots

Actual captures: payroll-batch-after-fr-dark-{1440,390,320}.png and detail/voucher captures. Replay: payroll-batch-after-browser.cjs; actual output payroll-batch-after-run.log. Query logs: payroll-dashboard-batch-red.log, payroll-dashboard-batch-green-sqlite.log and payroll-dashboard-batch-green-pg.log.

## Self-review against the guide

No cross-role data pooling, shared/global caching, or UI duplication. Authoritative existing calculator formulas retained; same source values and period/currency predicates, deterministic row ordering. Query count no longer grows per preview.

## Data

No migration, configuration defaults, financial entries or owner data changes. Tests use isolated data. Existing first-use BASE creation remains at most once when previews exist, not per contract.

## Speed

103 synthetic contracts: 623 to 11 SQL queries, 98.2% fewer. 3 and 23 contract sizes also measured; all green query counts were 11. This is a measured request optimization, not a production latency promise.

## Questions and gaps

The separate legacy float/date model and first-use component creation deserve scoped correctness review, not silent changes under performance work.
