# M4 · Contacts register query budget

## What I did

The genuine Sales Contacts register previously executed 35 SQL statements per ordinary warm visit in a disposable authenticated HTTP benchmark. The directory had performed reads for empty ID sets and four separate aggregate requests. Skip empty contact/enquiry/opportunity ID collections and consolidate the directory's four same-organization aggregates into one statement. Preserve existing formatting, closed opportunity exclusion, linked enquiry retrieval and non-directory behavior. No shared auth, tenant scope, workflows, lockfiles, or financial computation changes.

- `Modules/Sales/app/Services/SalesDashboardData.php`
- `Modules/Sales/tests/Feature/SalesTableTest.php`

## Checks

| Check                                    | Result                                                                                                                  |
| ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Test-first (SQLite)                      | Red as expected, 1 failed, 38 assertions: expected one combined aggregate statement, actual zero.                       |
| Focused Sales suite (SQLite)             | 10 passed, 188 assertions before adding the nonzero tenant test.                                                        |
| Nonzero/empty tenant regression (SQLite) | 2 passed, 54 assertions; 123.4567 forecast formats 123.46, Won/Lost excluded, independent organization totals excluded. |
| Focused full Sales suite (SQLite, final) | 11 passed, 194 assertions.                                                                                              |
| Scoped PHPStan                           | `{"tool":"phpstan","result":"passed","errors":0}`                                                                       |
| Scoped Pint                              | `{"tool":"pint","result":"passed"}`                                                                                     |

PostgreSQL 17 focused Sales: 11 passed, 194 assertions. Full repository CI and exact independent review remain separate gates. Candidate HTTP remeasurement completed; exact tested source `c7c1b9c6fdd69dca9977a30cbb28fff36f3ebb26`. Independent exact source/fixture review approved; hosted CI first run stopped at this report's Markdown formatting, corrected in this report-only follow-up.

## Screenshots

No visual layout or text changed; the directory's response shape and data are regression-tested. Browser walkthrough and integrated concurrent load remain in the release acceptance plan.

## Self-review against the guide

No changed UI/design tokens, language, module boundaries or permissions. The aggregate preserves existing float formatting semantics; this is not a new financial arithmetic policy.

## Data

No migrations or seeders changed. All local test fixtures are synthetic; no owner database migration or data changes.

## Speed

Exact pre-change source `1c5146e2af9df9a792c989c336bad9bd52e1351d` (app files identical to base `7a4070ebd9b2745d747c84c4958a304f9da601d3`). Actual PostgreSQL 17 and Redis 8 TLS, HTTPS nginx/PHP-FPM loopback diagnostic, genuine login:

| Sales Contacts, 25 synthetic contacts                                                      | SQL p95 | Decoded JSON bytes |
| ------------------------------------------------------------------------------------------ | ------: | -----------------: |
| Repeated cold transfer, 100 samples per 1/5/20 concurrent sessions                         |      35 |      248454–248456 |
| With browser-equivalent loaded translation key, 100 samples per 1/5/20 concurrent sessions |      35 |        10164–10166 |

The already existing locale-keyed Inertia optimization removes repeated translation transfer; the benchmark's cold control intentionally omits the key. No change in this PR is attributed to translations. The code change removes five statements in the pure contact-page case: two empty reads and three aggregate round trips. Exact candidate on the same tier25 fixture, warm transfer, OPcache disabled: all 300 timed requests passed; SQL count was 30 at 1, 5 and 20 concurrent clients. Matched p95 latency 202.381 / 232.924 / 644.008 ms versus baseline 238.198 / 242.140 / 734.084 ms. The ordinary 500 ms gate remains open at 20 concurrent clients. Decoded body unchanged; higher scale and separately verified OPcache configuration pending. No new index, cache or queue.

## Questions and gaps

Mixed directory pages, larger dataset and broader route budgets, production-like performance timing, staging infrastructure and final release acceptance remain separate gates. The local TCP FPM diagnostic cannot establish native Unix-socket/container isolation.
