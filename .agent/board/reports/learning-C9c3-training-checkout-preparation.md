# C9c3 — Exact training automatic checkout preparation

## Scope

The independently reviewed sandbox training seller policy now supports a
separate server-owned automatic execution: canonical accepted consent and
current held-seat digest, reviewed invoice, receivable and reservation in
one transaction. No provider dispatch, external payment, settlement or
course grant is enabled by this increment.

## Implementation

- Add explicit immutable execution purpose plus private training hold digest.
  Existing digital execution and invoice hash inputs remain exactly unchanged;
  training uses a separate version of each binding. Training cannot use the
  staff invoice path or a fixed-request/digital policy.
- Finance consumes a fresh exact Learning witness when preparing and replaying
  the reservation; a changed or expired held seat cannot authorize preparation.
  Historical accounting evidence remains valid after expiry rather than losing
  records or silently rewriting the original invoice.
- A real reviewed accepted order, independent configured tax/receivable/clearing
  approval and fake provider context underpin the test, with no provider
  create/confirm calls. The migration's downgrade refuses loss of training
  provenance.

## Verification

- Focused PostgreSQL integration initially failed eligibility before the
  implementation; then passed 30 assertions. The buyer, not the participant,
  can prepare; staff manual issuance fails; replay uses the same reservation,
  expiry stops new preparation, existing invoice and receivable remain
  verifiable. Exactly one invoice, one reservation, zero dispatch and grants.
- Full SQLite: 1,028 passed, 23,481 assertions, 131 skipped (including PostgreSQL-only tests).
- Fresh PostgreSQL including old digital browser-acceptance integration:
  47 tests passed, 2,160 assertions; zero missing foreign-key indexes.
- PHPStan, Pint for changed paths, Vite+ full formatting/lint and module boundary
  passed.

## Remaining

Training-specific dispatch proof, durable provider create and confirmation,
authoritative paid seat conversion and client-portal fulfillment still need
their own gates. No live credentials, rate defaults, deployment or customer
data.
