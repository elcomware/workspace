# C9c4 — Purpose-specific native training dispatch evidence

## Scope

A training checkout can now obtain an internal, one-shot dispatch permit
only after the current exact seat and independently reviewed finance
execution are revalidated. No public buyer release or training
fulfillment is exposed by this increment; the tests do not call a real
provider or charge money.

## Implementation

- Add native training-intent dispatch claim and immutable separate consent
  and held-seat digests. Database constraints prohibit mixed digital release
  and native training evidence; historical fixed and digital records remain
  valid. Rollback cannot erase training provenance.
- The shared purpose dispatcher delegates to the existing digital/fixed
  preflight unchanged and to the independently reviewed current execution
  for training. The expected buyer witness must match that returned by the
  current authoritative order lookup, not merely buyer ID or proof shape.
- Store exact purpose evidence when the claim commits. Reobserve it before
  external create alongside the original finance facts. Expiry or changed
  policy denies the provider; a replay cannot mint another claim.

## Verification

- PostgreSQL focus initially failed to create native training permit;
  44 assertions now pass, including expired seat, wrong participant and
  wrong intent, exact consent/seat provenance, no digital/file evidence,
  one-shot replay denial and expiry after claim blocking provider selection.
- Full SQLite: 1,028 passed, 23,481 assertions, 131 skipped (including PostgreSQL-only tests).
- Fresh PostgreSQL: 47 tests passed, 2,174 assertions; zero missing foreign-key indexes.
- Zero provider create/confirm calls, recorded hosted sessions and learner
  grants in this test.
- PHPStan, Pint, Vite+ and module boundary checks passed.

## Remaining

Normal buyer start/release and provider confirmation must be integrated
with authoritative training seat settlement and late review. No live
credentials or public launch.
