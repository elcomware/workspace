# C9c6 — Immediate native entitlement for an explicit self purchase

## Scope

A self-paced learner who is also the verified buyer now receives one native
course grant as part of the authoritative paid seat conversion. Buying for
someone else never grants the payer that course.

## Implementation

- Require the original accepted training consent's exact buyer and participant
  fingerprints to be identical, current verified buyer authority, independently
  verified settlement and available held capacity. No browser payment
  assertion or token bypass for a named other participant.
- Share the existing actual registration/grant construction with the private
  claim path; apply the same reviewed access duration and course release.
  Partial, late, mismatched or duplicate evidence cannot create a second grant.
- No schema change or provider-specific behavior.

## Verification

The integrated synthetic self-purchase initially reached settled but no
grant. After implementation, the four PostgreSQL integration tests passed
164 assertions: actual fake-provider full capture, immediately active self
grant, unrelated identity denied, repeat capture leaves one grant/posting;
named-participant and late-payment paths still pass.

Fresh PostgreSQL: 50 passed, 2,294 assertions; zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,481 assertions, 134 skipped. Final PHPStan, Pint, VP and the focused 39-assertion self-purchase test passed after removing an already-proven redundant null check.

## Remaining

The buyer-facing route, durable checkout queues and consent interface require
normal HTTP integration; visual proof follows after structural completion.
No real payment or production activation.
