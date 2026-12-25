# C9d3 — Training access status and verified payment receipt

## Scope

The normal client-portal payment screen now shows the actual native training
seat/registration state and the correct next action. A self purchaser with
an active verified grant receives a course link; a payer buying for another
person receives no learner grant ID or confidential progress. Late
settlement displays review rather than falsely offering course access.

## Implementation

- Exact current training buyer proof, offering and participant fingerprint
  identify the reserved seat. Only the self buyer's independently active
  LearnerAccess grant may be returned.
- The same payment route offers an authenticated receipt for a fully verified
  provider payment. Finance independently revalidates buyer, canonical order,
  complete settlement, actual issued invoice, authoritative posted capture and
  real payment reference. No provider tokens or external references are
  exposed. Another account cannot access or print the receipt.
- The printable page uses the existing official wordmark with its localized
  tagline, real seller and order/invoice/receipt references, exact formatted
  currency/amount, and a light print sheet for native print/save PDF. This
  is a payment receipt, not a new or invented statutory tax invoice.

## Verification

The two actual PostgreSQL payment HTTP/worker tests initially lacked native
training status. They now pass 226 assertions, covering unpaid receipt
denial, exact verified actual receipt, unrelated account denial, immediate
self course access, and late verified payment review without entitlement.
Synthetic provider only. PHPStan, Pint, TypeScript, SSR build, Vite+ and
module boundary pass.

Fresh PostgreSQL: 53 passed, 2,652 assertions; zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,481 assertions, 137 skipped (including PostgreSQL-only cases).

## Remaining

Actual browser and print-to-PDF evidence belongs to the full visual review.
Buyer verification-epoch hardening and operational readiness remain
separate. No live payment or deployment.
