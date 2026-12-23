# P8d4c — Personal calendar event delivery fences

## What I did

Internal single-job runner for explicitly staged, version-pinned personal occurrences on the current confirmed app-created Google calendar. Durable 90-second one-shot lease with one flight per connection, no automatic ambiguous retry, marker + ETag receipt, refresh-token rotation compare-and-swap, current consent/membership/generation/client binding/timing/provision checks before each separate provider HTTP call. The runner transmits a neutral title and opted-in timing only; no notes, private task title, URL, attendees or unrelated calendar. Disconnect cancels queued and running work. It does not remove remote events or pretend a network call already in flight can be recalled.

## Checks

| Check                                    | Result                                                                                            |
| ---------------------------------------- | ------------------------------------------------------------------------------------------------- |
| Red                                      | missing runner class                                                                              |
| SQLite fake transport                    | 5 passed, 48 assertions                                                                           |
| PostgreSQL 17 fake delivery/provisioning | 10 passed, 108 assertions                                                                         |
| Real separate PostgreSQL processes       | first fake-provider flight held; second refused before any call; first verified receipt persisted |
| Index audit                              | Missing foreign-key indexes: 0                                                                    |
| Targeted PostgreSQL migration down/up    | passed                                                                                            |
| PHPStan                                  | 0 errors                                                                                          |
| Scoped Pint                              | passed                                                                                            |
| Hosted CI                                | pending                                                                                           |

## Screenshots

No user-visible UI for this internal slice.

## Self-review against guide

No live credentials, live provider, queue scheduler or provisioning route activated. Per-call fence checked separately, including a real fake GET that disconnects mid-flow before PATCH. Ambiguous expired leases do not replay; subsequent local action remains pending/needs review. Stable provision ID is a historical fence, deliberately not a cascading FK that could erase immutable binding and allow old event adoption.

## Data

Additive nullable lease and receipt columns. Old maps without receipts can only be initialized with an explicit current confirmed provision and owned-event checks. Isolated synthetic databases only.

## Speed

Bounded exact row locks and short transactions; provider HTTP stays outside locks. Connection single-flight avoids concurrent refresh rotation. Outbox uses existing map/version and state indexes.

## Questions and gaps

User-visible explicit opt-in/provisioning and worker registration, reconciliation for expired ambiguous leases, update/cancel/delete safeguards, provider credential deployment and real consent approval remain separate. No working production Google sync claimed; no automatic provider activation.
