# C9c1 — Exact active training seat evidence for Finance

## Scope

Native training has a purpose-specific pre-payment witness. Digital release
evidence is not reused or weakened. This is an internal boundary only:
checkout preparation, dispatch, capture and learner fulfillment are not yet
enabled by this change.

## Implementation

- Current authoritative accepted order, exact consumed buyer consent and
  unchanged reviewed commercial and native course policy are checked together.
- The active prepaid seat must belong to that order, line, account, buyer,
  offering and policy; its reserved participant is checked internally.
  Expired, unavailable, changed or already settled seats return no witness.
- Finance validates the exact origin-aware buyer proof and canonical accepted
  training order before asking Learning for evidence. No raw participant email,
  fingerprint or claim token is passed to Finance. The opaque digest binds the
  exact hold and expiry; the witness is private and nonserializable.
- No schema changes, provider calls, accounting mutations, course grants or
  changes to existing digital/fixed-request paths.

## Verification

- PostgreSQL focused red-to-green: 20 assertions, including incorrect buyer,
  named participant, mismatched buyer witness, expired seat and changed capacity.
- Full SQLite: 1,028 passed, 23,481 assertions, 129 skipped (including PostgreSQL-only tests).
- Fresh isolated PostgreSQL: 45 tests passed, 2,109 assertions; zero missing
  foreign-key indexes.
- PHPStan, Vite+ checks and module import boundary passed.

## Remaining

Independently reviewed training-origin finance configuration, immutable
purpose-specific execution/dispatch evidence, authoritative settlement review
and single client-portal fulfillment remain separate implementation steps.
No provider activation, public instant-training claim or deployment.
