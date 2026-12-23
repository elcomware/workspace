# P8d2 — Calendar consent preactivation hardening

## Delivered

Wrong issuer is rejected before claim or provider calls. Current verified membership, generation and OAuth client configuration are rechecked after the code exchange and before retrieving provider identity; the final credential write uses fresh scoped locks and rechecks. Pending attempts and stored grants each bind to the exact configured client, and a refresh credential cannot be inherited by a new client even for the same Google subject. Disconnect remains local credential removal and generation invalidation.

## Verification

- Recovered five exact source files from independently approved tested receipt. Root actual SQLite and PostgreSQL 17 each 10 tests, 127 assertions, including existing organization Drive regression. Whole PHPStan zero and touched Pint passed. Fake HTTP only.
- Separate bounded outbox plan records authorized occurrence, idempotent generation/version, app-created calendar scope, stable event mapping, conflict/retry/reconciliation and disconnect policy.

## Remaining

No HTTP consent route, live provider call, calendar event or sync worker. A remote request already dispatched just before local revocation cannot be withdrawn atomically; later provider work must reconcile it. Explicit user consent and separate staging provider verification precede live activation. Hosted exact CI remains required.
