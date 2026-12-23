# M2 — first Support history uses current client context

## What I did

Support client-visible thread, message and ticket creation now validates the expected current account under a shared tenant-scoped project lock. Staff routes require explicit rendered context; the external portal forwards its already-authorized resolved account. Number allocation follows the lock. Project reassignment and first Support history cannot silently cross accounts. SQLite retains transaction semantics and PostgreSQL requires compatible transaction isolation; other first-history writers are separate.

## Checks

Exact source `1ecb4d751342ba33e6e86d3dce81a9881c62279b`, [hosted CI 51348132246](https://github.com/elcomware/workspace/actions/runs/51348132246): `completed / success`.

| Check                            | Command                                          | Real final output                                   |
| -------------------------------- | ------------------------------------------------ | --------------------------------------------------- |
| Isolated focused SQLite and PG17 | Support/Portal/Delivery suites                   | each 16 passed, 1023 assertions                     |
| Integrated focused PG17          | Support/Portal/Delivery + retained-context tests | 16 passed, 1119 assertions                          |
| Integrated parallel SQLite       | vendor/bin/pest --parallel --processes=4         | 799 tests, 775 passed, 24 skipped, 18119 assertions |
| Whole PHPStan                    | analyse --memory-limit=2G                        | 0 errors                                            |
| TypeScript                       | tsc --noEmit                                     | exit 0                                              |
| Formatting and module check      | scoped final Pint and xmod                       | passed, 0 refs                                      |
| Exact hosted full CI             | source link above                                | success                                             |

Four independently coordinated disposable PostgreSQL contention orders actually waited on transaction locks: transfer-first thread/ticket denied without new history; first history won then transfer denied. Stale ticket creation consumed no reference number. Missing/incompatible isolation is rejected. Independent read-only review of the integrated Support and retained-context code found no blocker.

## Screenshots

No new staff form exists for the legacy create routes; rendered accessible project context was verified in Inertia props. Client routes keep the current UI; earlier real client workflow evidence is not a new visual test of this concurrency slice.

## Self-review against the guide

Typed module contract, no cross-module direct model imports, existing permissions retained, short EN/FR validation message. No duplicate workspace navigation.

## Data

No migration, seeder, actual support message, customer record or real financial posting. Synthetic tests only.

## Speed

One scoped lock before first history and before numbering. Existing inbox 25/500 query counts 23/23; reply history 25/500 25/25, verified actual PostgreSQL. No extra background queue or cache.

## Questions and gaps

Other Delivery/Portal first-history writers and already-authorized in-flight revocation are not claimed race-free. Real staging host still pending.
