# M4 — measured ledger export and database statistics readiness

## What I did

Measured exact unpaginated General Ledger CSV and posted P&L JSON in a disposable Linux HTTPS lab (PostgreSQL 17.12, Redis 8.0.2, nginx 1.26.3, PHP 8.4.29 FPM with OPcache, verified TLS). The original application archive was main `2291889332ad0433ad3adfb6c0e98b675325d6c3`; the same source was restored for the final gate tests. No real production records or posting code used.

Found a reproducible 10,000-row cold query problem before PostgreSQL statistics existed, traced through DB::listen during both HTTP handle and streamed response content. Independently tried and rejected two additive index combinations and a PostgreSQL lateral lookup (worse cold window). No speculative schema or query change ships. A strict owner-only, TLS/target/schema-checked, bounded statistics maintenance gate is now documented and executable after committed logical restore or bulk ledger load, before traffic opens. No global planner knobs, no maintenance in app startup or runtime request.

## Checks

| Observed check                                                                                | Actual result                                                                                       |
| --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| Baseline authenticated HTTPS, 25/500/10k × 1/5/20, 30 warm then 100 measured, two read routes | 1800/1800 measured; 540 warm requests; exact CSV rows and stable bytes                              |
| Actual cursor listener, 10k                                                                   | 14 SQL queries including one ordered cursor; cold currency 6886.55ms + cursor 9274.57ms             |
| Actual query plans, no analyzed stats                                                         | estimated 1 vs actual 10000 rows; 49,995,000 and 99,990,000 discarded comparisons                   |
| Natural autoanalyze, same fixture                                                             | row estimates 10000/20000; currency 9.06ms, cursor26.82ms                                           |
| Tried index and read-query variants                                                           | both indices and lateral cold cursor not acceptable; not included                                   |
| Explicit owner statistics gate, 10k                                                           | 64ms, both last_analyze fresh; first exact export 167.569ms, next two p95 133.249ms                 |
| Actual final SQL script with wrong approved DB                                                | nonzero, target/TLS/owner mismatch, no maintenance                                                  |
| Actual final SQL script correct approved disposable DB                                        | workspace ledger statistics ready; first export 141.611ms, 10000 exact rows and 866738B             |
| Repeated post-gate warmed 10k matrix                                                          | 600/600 measured; 180 warm requests; unchanged exact CSV                                            |
| Exact source hosted CI                                                                        | [51348500815](https://github.com/elcomware/workspace/actions/runs/51348500815), completed / success |
| Ten-minute 50/50 mixed soak after verified statistics gate                                    | 29311/29311 successful requests, 20 simultaneous sessions, 600.5s                                   |

### Baseline warm p95 (milliseconds)

| Tier             | Ledger export 1 / 5 / 20 clients | Finance report 1 / 5 / 20 |
| ---------------- | -------------------------------- | ------------------------- |
| 25               | 52 / 98 / 201                    | 56 / 130 / 189            |
| 500              | 146 / 174 / 474                  | 73 / 69 / 178             |
| 10000            | 142 / 186 / 841                  | 63 / 71 / 222             |
| 10000 after gate | 134 / 175 / 857                  | 63 / 77 / 233             |

Full CSV body was read and verified, including every expected row, exact running balance and stable bytes (2,054 / 41,732 / 866,738). The 10k repeat after gate is within the complex warm 1s p95 target. FPM measured per-request allocation at 500/10k up to 6MiB for ledger export and 8MiB for the comparative report; this is not unique process RSS. In the mixed soak, ledger p95 778.808ms (first byte 204.608ms), report p95 172.888ms; 14658 exact ledgers and 14653 report responses, zero errors, same FPM peak (6MiB/8MiB). The original ten-minute OS sampler could not access the per-task children file. A separate 60-second 20-client mixed diagnostic with the adapted same-owner process sampler returned 72 samples including login and 24 workers throughout: peak single-worker RSS 58.1MiB, peak summed worker RSS 1248MiB (includes shared mappings). The diagnostic completed 2691/2691 exact read requests without error. This is an observed short diagnostic, not unique RAM, a separate latency acceptance baseline, or ten-minute process RSS.

## Screenshots

No UI change. Actual authenticated HTTP, body bytes and query plans, with private synthetic fixtures and local records.

## Self-review against the guide

No posting, currency, account scope, report order, statement, schema, UI or runtime data behavior changed. Explicit operational owner gate only; normal autovacuum remains unchanged.

## Data

No production database or real provider. No new migration, seeder or posting action. Every load used a fresh disposable named database. PostgreSQL maintenance is owner-approved and must be verified against the target separately, not blindly run on a real system.

## Speed

No extra application query or index. Statistic updates happen only before reopening an imported/restored target. The exact baseline query has one streamed cursor; application memory and response metrics were recorded above, not assumed for actual target hosting.

## Questions and gaps

The un-analyzed cold path is demonstrably expensive. The new operation prevents reopening in that state; it is not a claim that arbitrary statistics-absent live queries are fast. Actual target-host routine monitoring, longer process-memory verification and other release workloads remain separate gates.
