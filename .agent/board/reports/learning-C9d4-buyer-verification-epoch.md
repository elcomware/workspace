# C9d4 — Pin training buyer verification epoch

## Scope

Training checkout consent binds to the current verified buyer identity, not merely the same account and email. A later re-verification cannot silently revive an old purchase proof.

## Implementation

- Record the actual verified instant when creating a new intent. Historical intents are not assigned guessed provenance.
- Require the matching verification epoch for current intent, consumption, order lookup and batch purchase listing. Re-verification permits a fresh intent; outstanding intent limits remain account-wide.
- Preserve historical finance records. Recovery of an older order requires an explicit support process rather than automatic identity rebinding. The PostgreSQL migration rejects rollback while recorded provenance exists.

## Verification

The PostgreSQL regression reproduced stale consent after the same email was reverified. The corrected tests cover current proof, stale checkout and order access, batch listing, replay and a distinct fresh intent. Focused paid-seat suite: seven tests, 192 assertions. Fresh PostgreSQL: 54 tests, 2,663 assertions; zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,481 assertions, 138 skipped. PHPStan, Vite+ and module isolation passed.

## Remaining

Visual acceptance and operational reviews remain independent release gates. No live payments, production data changes or deployment.
