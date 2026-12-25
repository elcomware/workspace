# C9d1 — Actual native course quote and explicit purchase consent

## Scope

The single client portal has a native self-paced course purchase workflow
when its exact reviewed commercial and sandbox finance configuration is
available. The feature defaults off and retains the existing request-based
training and participant claim flows.

## Implementation

- A separate default-off training gate requires current reviewed public
  seller, native offering/price, approved training income and automatic
  policy, the exact supported sandbox browser provider, confirmation and
  finalization readiness. No production provider credentials or invented
  finance or tax configuration.
- Private quote shows canonical bilingual scope, terms, amount, tax and
  participant selection. Session-bound opaque review handle, explicit consent,
  correct current user/organization/offering and reviewed scope are
  revalidated before purchase. Order and hold commit together. Browser
  amounts are ignored and replay uses the original order.
- The existing client registration panel exposes Buy course only when
  available, retaining Reserve and Claim as alternative genuine views.
  Review is a sequential step in that view, not another navigation tab.
  A separately named learner receives private claim details; no code is
  embedded in a URL. Self purchaser continues directly to the existing
  payment route.
- Existing fixed-request access remains available when the gate is off.
  The approved actual production mapping exemplar and real provider remain
  operational prerequisites, not enabled by this change.

## Verification

PostgreSQL HTTP test: initial missing route, then disabled gate and exact
review workflow passed 61 assertions. Invalid consent and another verified
identity denied; caller-supplied total ignored; replay creates one order and
seat with no invoice, payment or grant before payment start. Actual payment
page receives the canonical amount. TypeScript, SSR build, PHPStan, Pint,
Vite+ and module boundary passed.

Fresh PostgreSQL: 53 passed, 2,537 assertions; zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,481 assertions, 137 skipped (including PostgreSQL-only cases).

## Remaining

Unify the purchases register with native course orders, add meaningful
post-payment course/claim links, and verify actual browser screens against
the approved visual references. No live charge or deployment.
