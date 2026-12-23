# P8c · Internal calendar projection

## Delivered

Bounded, authorized calendar projection across owner-private personal work, assigned delivery tasks, owned objectives and permitted ready marketing schedules. Explicit date windows, stable order and keyset pagination; no cross-module imports.

## Verification

Root fresh SQLite and PostgreSQL 17 each: 3 tests / 30 assertions. PHPStan and Pint passed. Independent source review approved.

## Limits

Internal projection only; no public cursor serialization, no calendar UI, no Google delivery or external connection. HTTP and encrypted cursor boundary follow separately. No production deployment.
