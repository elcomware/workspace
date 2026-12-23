# P8d.4b · Durable single-use Google Calendar provisioning claim

## What I did

Explicit local owner request creates a single ready claim for the current connected identity. Begin and authorize dispatch are individually committed one-time transitions, outside any outer transaction. Capability is random, only hashed at rest. Repeated begin, concurrent dispatch, expiration, ambiguous result, disconnected/reconnected identity cannot recycle the claim. Late confirmation cannot persist a destination after disconnect. This is a conservative local guard; no Calendar create invocation or live provider operation is introduced.

- Add `personal_calendar_provisions` with tenant/connection identity, current generation/client/subject fingerprint, state and hidden capability digest, timestamps and hidden provider destination. One row per local connection.
- `PersonalCalendarProvisioning`: lock current verified user, active own membership, exact grant and connection, claim row. Durable pre-dispatch fence; only same current authorized holder may finish. Ambiguous/malformed receipt quarantined, must not retry automatically.
- `PersonalGoogleCalendarConnections`: atomic local invalidation on generation-changing lifecycle paths alongside pending outbox cancellation.
- Feature tests and PostgreSQL subprocess harness with real blocker chains for duplicate begin, dispatch, disconnect and late receipt.

## Checks

| Check                  | Command                                                                                       | Real result                                                                                                                                  |
| ---------------------- | --------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| Red                    | feature before service                                                                        | five missing class errors                                                                                                                    |
| SQLite                 | `php vendor/bin/pest Modules/Integrations/tests/Feature/PersonalCalendarProvisioningTest.php` | 5 passed, 60 assertions                                                                                                                      |
| PostgreSQL 17          | same on dedicated disposable DB                                                               | 5 passed, 60 assertions                                                                                                                      |
| PostgreSQL index audit | `php artisan db:index-audit` on local stack                                                   | 0 missing indexes after independent M4 correction                                                                                            |
| Real PG races          | `php scripts/verify-personal-calendar-provisioning-race.php`                                  | begin two waiters one capability/409; dispatch two waiters one irreversible dispatch; disconnect blocked dispatch409 and late receipt denied |
| PHPStan                | whole repository                                                                              | `"result":"passed","errors":0`                                                                                                               |
| Pint                   | scoped files                                                                                  | passed                                                                                                                                       |
| Full exact hosted CI   | PR                                                                                            | pending                                                                                                                                      |

## Screenshots

None, internal service only. No UI, sync activation, worker or real Google request in this slice.

## Self-review against the guide

Minimal owner-scoped metadata, no clear token or provider body returned in UI, no retry on ambiguous create. Claim uniqueness covers the current local connection lifetime only; deletion/recreation or another identity requires separate reconciliation. Provider call after last successful dispatch fence cannot be rolled back; any in-flight external write is reconciled explicitly, not hidden or deleted.

## Data

Additive migration; no seeded real connection. HTTP fakes only. All migrations and race subprocesses run on explicitly named isolated scratch databases. No user's account or provider token touched.

## Speed

One bounded local row lock per claim after owner/connection checks; unique tenant/connection key, no loops over unrelated records, no external calls in transaction. No queue worker activated.

## Questions and gaps

Actual dispatch orchestration, explicit app-created calendar opt-in UI, grant refresh/rotation storage, provider call fences per HTTP request, event mapping and lease, conflict resolution and reconciliation remain. Existing disconnect can invalidate an in-flight local claim but cannot cancel network I/O already dispatched. Do not enable provider calls or claim live sync until those acceptance gates pass.
