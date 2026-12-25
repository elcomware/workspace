# C5 — Continued dispute hold resolution

## Scope

A continued dispute hold can be lifted only through a separately requested and independently approved release review. A release is not a refund, financial correction, verified payment, delivery grant, or entitlement action. Only the exact continued case is affected. Rejected and expired requests leave the hold in force, with retained history; a new independent request may follow. A protected new request records exact current order/invoice/billing identity, known current verified received/remaining, and a seven-day expiry. Approving requires the unchanged current source and current reviewer authorization. Original cases, holds, decisions and accounting records remain unchanged.

The internal `lockContinuedHold` witness supports the separate manual refund reservation lane. No release UI or refund reservation introduced here; the future refund reservation implementation must atomically deny release while a pending or approved reservation exists. No cash or provider operation.

## Evidence

- Actual synthetic PostgreSQL feature suite seven passing tests, 120 assertions, including unknown billing and revoked reviewer. Exact PostgreSQL index audit reports zero missing foreign-key indexes.
- Actual separate PostgreSQL race-only test: one passing test, 27 assertions, confirmed two independent connections waited on the held organization row for both competing requests and concurrent approval replay. Exactly one request and one decision, retained original hold and decision, no financial writes.
- Scoped PHPStan zero errors. Pint checked. Hosted whole gate remains required.
- Additive migration protects retained history on rollback. Case/request/approval/reviewer foreign keys have supporting indexes. A partial unique index forbids multiple approved release decisions per case.

## Operational boundaries

No owner records or production state accessed. Concurrency test is opt-in only on a freshly migrated synthetic PostgreSQL database named `c5_release_race_*` with matching explicit `C5_RELEASE_RACE_DB`. No deployment, external communication, authorization to refund or monetary execution. Current hold revision increments on append of release request or decision, and other cases continue to block access independently.
