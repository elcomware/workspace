# C6b2d · Bounded hosted checkout rechecks

## Done

Internal unique confirmation job and notification trigger map only a provider-checked opaque identity to the exact recorded sandbox session. Notification does not establish payment. No public callback route is added. The job carries only local organization/reservation IDs. No new provider collection or retry of uncertain creation.

A durable tenant-scoped operational row claims the cooldown before the authoritative provider read, even when stored identity is temporarily unavailable. Both notification and authorized refresh use the same cooldown, independent of queue uniqueness. The provider read remains outside the lock and still validates all pinned evidence; late job result cannot overwrite newer recheck state. Automatic reads stop after eight claims, after an authoritative nonpending result, or when an actual capture observation exists. Pending/unavailable retries back off to at most one hour; an explicitly authorized refresh remains subject to a one-minute cooldown. This is operational state, not accounting or paid status.

The operator-only due command queues at most 20 by default, hard maximum 50; the standard Laravel scheduler runs this command every minute only if both gates are explicitly enabled. Independent configuration defaults off. Migration preserves stored recheck history on rollback.

## Verification

Actual combined #469 synthetic PostgreSQL confirmation and capture-to-entitlement tests: 8 passed, 295 assertions; database index audit: 0 missing foreign-key indexes; module isolation: 0 refs; targeted PHPStan: 0 errors; Pint: passed. No live provider credentials or calls. Hosted exact CI will be recorded in PR. No screenshots: internal job and CLI only.

## Remaining

Enable neither confirmation nor reconciliation in production yet. Reviewed provider callback route, buyer-authorized refresh, production readiness separately controlled. Durable capture finalization and accounting remain separate authoritative paths.
