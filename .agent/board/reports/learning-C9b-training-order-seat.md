# C9b — Accepted training order and atomic capacity hold

## Scope

The native self-paced course pathway now converts an explicitly confirmed,
buyer-bound training consent into a Sales order with the distinct training
origin and a native Learning seat in one transaction. It cannot create an
invoice, request payment, or issue a course grant on this evidence alone.
Fixed-request and digital order behavior remains distinct.

## Implementation

- Sales reuses the verified buyer account service, without connecting unrelated
  CRM accounts by email. Accepted order facts and consumed consent are immutable
  and cross-checked; the participant fingerprint remains private.
- Learning owns capacity and the actual seat. A failed final allocation rolls
  back the buyer account, order and consent consumption together. Replays use
  the original order/seat, do not duplicate capacity and cannot recreate a
  missing hold. Prior expiry is not extended automatically.
- Portal buyer proof validates the exact training intent, order and line.
  A separately named participant with verified identity still receives no
  course access until authoritative Finance settlement.
- Two additive migrations constrain consent consumption and the explicit
  training order origin. Rollback is not an automatic production downgrade
  once records have been created; use reviewed data-preserving release steps.

## Verification

- Full SQLite suite: 1,028 passed, 23,481 assertions; 128 skipped including PostgreSQL-only cases.
- Fresh isolated PostgreSQL: 44 tests passed, 2,089 assertions; zero missing
  foreign-key indexes.
- Two independent PostgreSQL workers contested one remaining seat. Exactly one
  accepted order, one held seat, one consumed consent and one buyer account
  committed; the other received a capacity denial. Zero course grants.
- Tests reject unconfirmed consent, a different buyer, participant substitution,
  duplicate allocation and missing-hold replay; payment remains pending.
- PHPStan passed; Vite+ formatting/lint and module boundary gate passed.
- No live provider calls, emails, payments or production data.

## Remaining boundary

Finance must still validate the exact current hold and independently reviewed
commercial configuration before a hosted checkout. Settlement, late-payment
review and participant fulfillment must be tested as separate authoritative
transitions. No publicly advertised instant training purchase or production
activation until those gates pass.
