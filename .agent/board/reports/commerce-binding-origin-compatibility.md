# Order billing fingerprint upgrade compatibility

## What I did

The accepted order contract added a trailing origin discriminator after Finance began persisting its exact order/invoice binding. Hashing the full DTO made old, otherwise valid fixed-request evidence unreadable. Replaced implicit object JSON with an explicit historical fixed-request field list in original order (v1 byte shape). New digital-origin evidence has a distinct versioned domain and cannot match staff-recorded evidence. The read and idempotent linkage paths compare canonical and exact transitional fixed-origin shape, never mutate stored hashes. Existing receipt-source evidence that binds the stored hash is therefore unchanged. Staff-selected manual review refuses digital origin; future authenticated buyer claim has its own boundary.

## Checks

- RED PostgreSQL populated synthetic order, independently reviewed issued invoice, persisted historical before-origin hash: existing lookup returned null instead of exact 1126 remaining.
- GREEN same real PostgreSQL fixture, targeted OrderBillingLinkTest: 6 passed / 83 assertions. Pre-origin byte shape equals canonical v1, both historical fixed and transitional fixed hashes remain readable and unchanged in storage, digital-domain cannot match historical fixed, changed accepted terms makes old evidence unavailable. Existing exact protected receipt flow still passes.
- Target PHPStan 0, touched Pint passed. Hosted exact branch gate required. No production DB or real funds touched.

## Screenshots

Backend-only maintenance integrity fix, no UI.

## Self-review against the guide

No historical rewrite, schema, workflow, lockfile, new role or permission. Stable explicit contract fields with versioned origin distinction. Receipt approval and money semantics unchanged.

## Data

No migration. Existing fixed hashes remain unchanged; the exact transitional fixed-origin appended hash can still be read. Digital versioned evidence is a different domain and cannot masquerade as staff-recorded evidence. No fabricated or migrated commercial values.

## Speed

Same exact entity-scoped financial evidence queries; canonical and transitional digest computation from one verified evidence read. No global scans.

## Questions and gaps

Future digital claim and capture authority still requires the verified buyer/proof and separately approved accounting policy. Any caller comparing stored Finance bindings must use `OrderInvoiceEvidence::matches` rather than comparing a newly generated digest directly. C3c candidate coordination needed before integration.
