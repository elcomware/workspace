# C9c5 — Authoritative paid seat and late-payment review

## Scope

A verified native training provider capture is posted to the exact reviewed
Finance receivable first. Learning then independently reads the authoritative
full settlement and immutable training consent/seat dispatch lineage.
Timely payment retains a dedicated paid, unclaimed seat after the temporary
hold expires; late or incompatible payment is recorded for review without
granting access or displacing someone else's reservation.

## Implementation

- Neutral Finance and Learning contracts default unavailable when modules are
  absent. No provider-specific code or client-supplied paid flag crosses
  this boundary.
- Training-specific capture completion verifies persisted accounting,
  original execution, claim and preflight. Settlement and capacity state are
  idempotent; paid unclaimed seats count against capacity. The buyer cannot
  claim a separately named participant's course. The verified participant
  can claim after the temporary checkout clock, within the actual course
  access window. Late review remains independent; no automatic refund.
- The additive paid-state migration preserves settled unclaimed capacity and
  guards destructive rollback. Staff review shows paid awaiting participant,
  not an expired hold; existing confirmed grants and fixed-request behavior
  retain their own semantics. English/French labels are explicit.

## Verification

- Actual PostgreSQL integrated synthetic provider flow failed before the new
  settlement transition; now 3 tests and 125 assertions pass. One fake create
  and one authoritative confirmation in each purchase, outside database
  transaction. Accounting posts exactly once. Timely named participant
  obtains access after hold expiry, buyer cannot claim; an additional order
  can occupy the second seat but a further order is rejected. Late payment
  remains verified and review-required with zero grants. Replays do not
  duplicate payment or enrollment.
- Fresh PostgreSQL: 49 passed, 2,255 assertions; zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,481 assertions, 133 skipped (including PostgreSQL-only cases).
- PHPStan, Pint, Vite+ formatting/lint, TypeScript, SSR build and module
  boundary checks passed.

## Remaining

Self-payer immediate entitlement and the actual buyer checkout start/release
and training consent portal workflow still need integration and visual proof.
No live credentials, deployment or real customer data.
