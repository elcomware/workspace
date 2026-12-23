# M2 — retained client context before projection

## What I did

External project views, staff client preview, branding reads and invitation delivery require consistent current tenant/account evidence across retained grants and invitations. Existing history is not deleted or reassigned. Selected project checks do not depend on sidebar history; optional candidate discovery is bounded, and clean historical rows are not materialized in PHP. Removed an artificial history ceiling; the actual 65th valid invitation and acceptance remain usable. Missing contact source fails closed.

## Checks

Exact source `ad7b600b27f29050d21a64803b737bb81cd90fd2` [hosted CI 51344866504](https://github.com/elcomware/workspace/actions/runs/51344866504): `completed / success`.

| Check                                                              | Command                                                                                                                                     | Real final output                                     |
| ------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- |
| SQLite scoped Portal + Transfer                                    | vendor/bin/pest tests/Feature/Workspace/Portal Modules/Portal/tests/Feature tests/Feature/Workspace/Delivery/ProjectTransferHistoryTest.php | `9 passed, 861 assertions`                            |
| PostgreSQL 17 scoped same suites                                   | disposable PostgreSQL, same test paths                                                                                                      | `9 passed, 861 assertions`                            |
| Static                                                             | scoped PHPStan, Pint, module check                                                                                                          | `0 errors`, `passed`, `0 refs`                        |
| Hosted full CI                                                     | exact source job link above                                                                                                                 | success                                               |
| Full integrated local tests including subsequent Support candidate | parallel Pest                                                                                                                               | `799 tests, 775 passed, 24 skipped, 18119 assertions` |

Genuine synthetic invitation issue/acceptance was exercised with a faked notification; there is no real delivery. Independent source-only reviewers checked the corrected query and boundary; earlier proposed caps were removed rather than accepting self-denial.

## Screenshots

No new screen or styling code in this slice. Client/preview routes are verified by actual HTTP Inertia tests. Earlier separate browser evidence covers valid flows; this is not a new visual pass.

## Self-review against the guide

Uses tenant-scoped typed Sales/Delivery contracts, current sharing and role checks, no cross-module direct table references, no new labels, and no client history changes. Optional navigation bound is separate from selected-project authorization.

## Data

No migration, seeder, posted financial data or real client change. Synthetic legacy history only; no owner database changes.

## Speed

In a separate indexed disposable PostgreSQL SQL reproduction, 25 clean grant/invitation histories took 0.068/0.065 ms, 10,000 clean took 5.679/4.194 ms; late mismatch took 4.140/3.852 ms. Batched queries returned only the mixed project (7.830/7.227 ms, no temp spill). Two verification statements per bounded candidate set; at most one unsafe ID returned per source/project. Clean proof can scan all retained rows. These are reproduced plan timings, not request-level or production-host measurements.

## Questions and gaps

Retained evidence only, not a proof about overwritten imported history. Separate first-history writer concurrency and live reauthorization remain open. No real provider, actual target host or all-client production acceptance claimed.
