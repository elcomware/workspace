# P8d4d — Explicit personal calendar queue activation

## What I did

Added a default-disabled deployment switch and dedicated transactional database queue. An explicit single-occurrence request stages its version-pinned outbox record and inserts an ID-only queue message in the same transaction. The worker reloads the owner and the delivery engine rechecks authorization, exact version, current consent generation, grant, provision and lease. Activation is checked before starting and immediately before each provider call. No endpoint, scheduler, real provider or worker deployment was activated.

## Checks

- Red: the explicit queue could not run without the transactional connection configuration.
- SQLite and PostgreSQL 17: 7 tests, 82 assertions passed on each.
- Real database queue with fake provider: rollback removed both rows; disabled worker consumed its queue receipt without any provider request; explicit same-version re-enqueue delivered once; switching activation off during a fake GET prevented PATCH and preserved the previous confirmed version.
- Scoped PHPStan: 0 errors. Scoped Pint passed.
- Independent review found no privacy or transaction blocker. Implemented both additional activation tests requested by the reviewer.
- Hosted CI: pending.

## Screenshots

No user-facing route or UI has been enabled in this internal slice.

## Self-review against guide

The queue payload stores only the outbox ID, not user, task title, private notes or provider credentials. One attempt and non-reclaimed leases prevent automatic ambiguous replay. The deployment flag is process-local; dedicated workers must be restarted or reloaded on a deployment configuration change. A provider request already in flight cannot be recalled.

## Data and speed

No new schema. Uses the existing jobs and outbox tables and bounded exact-identity lookup. No HTTP while a database transaction is held.

## Questions and gaps

Production activation remains disabled. Future owner-only UI must expose pending status and explicit same-version retry after a disabled or busy worker consumes the queue row; expired ambiguous running leases require reviewed reconciliation, not automatic replay. Consent callback, explicit calendar provisioning, share UI, throttling and actual provider verification remain separate. No claim of functioning Google sync in production.
