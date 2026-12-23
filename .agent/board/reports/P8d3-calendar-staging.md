# P8d.3 · Personal Google Calendar sync staging

## Delivered

An explicitly chosen current personal occurrence may be staged locally by its verified active owner, with current occurrence version and exact successful consent generation. A stable event ID derives from the configured installation namespace, tenant, member and occurrence. No titles, notes, credential tokens or shared project data in the map/outbox. Same version is idempotent; a newer staged version supersedes the prior pending entry.

A new, failed or abandoned consent attempt invalidates the old grant for staging, and generation-changing operations cancel pending work atomically. An old mapping is never silently reassigned to a new account or grant. Existing grants require a fresh successful consent after the new generation binding is installed. Configure a stable deployment-specific WORKSPACE_GOOGLE_CALENDAR_EVENT_NAMESPACE; changing it fails closed on existing IDs.

## Verification

Red missing stage action, then green SQLite and PostgreSQL 17 each 7 tests, 93 assertions, full PHPStan and Pint. Wrong tenant/owner, stale version, skipped occurrence, unverified or suspended actor, changed namespace, aborted reconnect and rollback checked. Local stage never sends Google requests.

Actual independent PostgreSQL workers, observed using pg_blocking_pids, returned one identical duplicate receipt and one mapping/job. A stage blocked on its connection until real disconnect committed then returned 409; the already committed pending job cancelled in the same transaction as credential clearing, no extra map or job. Only synthetic OAuth fixtures (two requests) were used.

## Limits

No external calendar provisioning, worker, OAuth account connection, event delivery, automatic synchronization or UI. Google transport and explicit authorized delivery are separate; disconnect cannot be described as deleting already delivered events.
