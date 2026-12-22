# M4 · Established Finance views no longer require a write lock

## What I did

Normal Finance GET requests were taking an unconditional legal-entity row lock to ensure the current accounting window existed, even when the chart and all periods were already present. Preserve the existing first-use chart creation and locked/revalidated period provisioning, but use a single read-only preflight to skip the lock on complete windows. The same shared monthly overlap computation drives both preflight and provisioning. No date policy, amounts, postings, statutory rules, invoice or payment write action changed.

## Checks

- Red regression: complete fiscal window still called the legal entity lock contract once. Actual PostgreSQL read-only route probe: all 10 requested views returned HTTP 500 before the change.
- Coverage clarification from the next M4 measurement: `section=journal`, `section=health`, `section=projects`, and `section=ratios` were unknown section parameters and therefore resolved to Overview. The table below describes the exact original requested paths, not ten distinct section screens. The follow-up billing-read report verifies all ten actual Finance sections and four report subviews with their resolved section/view recorded.
- Green actual read-only PostgreSQL kernel requests, same isolated seed and exact probe: all 10 views HTTP 200. Established finance no longer attempts the write lock. This is not a throughput benchmark: previous failed requests did not finish loading their data.

| View          | SQL queries | Kernel ms (one local sample) |
| ------------- | ----------: | ---------------------------: |
| Default       |          34 |                        89.00 |
| Overview      |          34 |                       110.30 |
| Journal       |          34 |                        86.73 |
| Ledger        |          26 |                        65.79 |
| Trial balance |          27 |                        60.57 |
| Periods       |          28 |                        63.50 |
| Invoices      |          38 |                       128.81 |
| Health        |          34 |                       106.48 |
| Projects      |          34 |                        72.96 |
| Ratios        |          34 |                        81.23 |

- Targeted SQLite and isolated PostgreSQL 12 tests/257 assertions each. Covers no lock or write for a complete short window, first provisioning, closed periods preserved, missing interval restored via original lock path, partial overlap policy and tenant isolation, as well as authoritative accounting years and ledger report regressions.
- PHPStan and Pint passed. Exact hosted CI and independent review required.

## Screenshots

No visible UI change. Actual application HTTP read-only kernel requests provide the runtime evidence; no assertion of full visual approval.

## Self-review against the guide

Do not assume 12 monthly rows: use the same overlap and exact selected year window as before. No guessed periods; missing/inactive timeline returns without provisioning. When a genuine gap exists, resolve current entity and window again inside its original lock/transaction. Existing chart setup still performs necessary writes; normal established reads do not.

## Data

No migration, seeder or actual financial write changes. All tests use isolated synthetic data. The measured PostgreSQL session used `default_transaction_read_only=on` and the existing freshcheck guard; no actual provider or posting action.

## Speed

No extra query in the complete case beyond the already required timeline and periods reads; avoid unnecessary entity lock and transaction. A missing period requires a preflight and locked recheck (bounded additional reads, preserving concurrency safety). 7 of 10 views exceed the ordinary 30-query target, so this clears the read-only blocker but not the whole performance goal.

## Questions and gaps

Duplicate billing list reads, remaining route budgets, Redis warm load, actual staging latency and read/write workload concurrency remain. Existing first-use provisioning intentionally writes; do not claim that every Finance request is indefinitely read-only.
