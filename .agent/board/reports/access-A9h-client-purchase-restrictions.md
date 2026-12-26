# Access A9h — independent digital purchase access restrictions

## What I did

- Added exact `access.client_purchases.hold`, `release`, and `revoke` operations. Existing concrete Access administrators get matching operations; manage remains view-only and wildcard requires explicit delegation.
- Current staff actor, distinct client, exact tenant, generation-one grant, verified intent and accepted commercial snapshot are checked before recording the action. Expected append-history revision prevents stale/replayed changes; reason required. Release references an actual active hold. No money, order settlement, payment dispute, download or provider configuration changes.
- Existing independent restriction history and legacy internal action semantics are preserved. One compact confirmation dialog offers only authorized operations; release hold identities are provided only to separately authorized release operators. Finance authority and access window remain independent.

## Checks

- Final SQLite full suite: 1,068 passed, 25,092 assertions, 140 skipped (1,208 total).
- PostgreSQL focused: 10 passed, 1,181 assertions, zero missing foreign-key indexes, including original signature generation restrictions.
- PHPStan zero errors; Pint, TypeScript, SSR/client builds, Vite+ 1,586 formatted/624 linted; 7,476 EN/FR keys, module refs 0, token check clean, 10 Node tests.
- Actual synthetic file, signature and letterhead purchase journeys prove hold, release, revoke, wrong client/hold and stale revision, hold-only operator cannot release/revoke, private IDs hidden. Actual download denied while held, works after local release if eligible, and still denied when independent finance dispute remains. Existing rate limit was reached in an intermediate test; advanced the synthetic clock past its normal window and reran without relaxing the throttle.

## Screenshots

Actual synthetic PostgreSQL purchase in Chromium: English desktop hold and release; financial dispute still denies buyer download via actual route (404). French dark mobile confirmation/cancel, shorter accurate access-only wording, no horizontal overflow or browser errors. Inspected both screenshots.

## Self-review against the guide

Shared chiseled modal, exact resource operation, concise scope explanation and review reason. No global suspension or financial authorization.

## Data

One additive permission migration. All test orders/identities synthetic; no live payment, email or deployment.

## Speed

The scope is one grant under current permission witnesses and the existing bounded append-only restriction history, not a full client or payment scan.

## Questions and gaps

Client invitations, tenant-local account security, historical training purchase access, and remaining route-family audit continue separately.
