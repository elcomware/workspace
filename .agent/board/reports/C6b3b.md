# C6b3b · System-origin automatic digital checkout preparation

## Done

An authenticated exact accepted digital buyer and a current independently reviewed seller/publication policy can prepare the exact invoice, frozen reviewed tax, receivable journal and one pinned provider reservation atomically. The existing canonical calculation, issue numbering, income mapping, journal and reservation rules are reused. No fake staff Membership, human approval per sale, rate invention or provider creation. Staff paths retain their actual actor; only exact tenant-scoped execution lineage permits null actor for these five financial source records. Historical invoice and receivable digests are distinct for automatic origin; existing historical staff and capture evidence remains unchanged. Revocation blocks new dispatch even after preparation, but never destroys independently verified funds or accounting.

The private-constructor, nonserializable execution permit is minted only in the original top-level PostgreSQL transaction after current buyer, seller, policy, protected approval, scope, hold, digital metadata and configured provider locks are established. Each action checks the exact connection/backend/xid and durable execution/current policy binding; no cross-transaction cache. This removes repeated full checks within the same already-locked preparation. A fresh later dispatch independently rechecks current authority and actual byte readiness, and confirmation remains independent.

## Verification

Exact combined #484 candidate: actual synthetic PostgreSQL 28 passed / 853 assertions (automatic preparation, policy, reviewed staff finance, reservation, confirmation, real buyer checkout and refund evidence). Actual second buyer uses same policy without individual staff approval; explicit fake create/authoritative confirmation -> real Finance payment/posting -> one Portal grant after policy revocation for new dispatch, with replay and failure rollback. DB actor XOR, foreign-order, cross-transaction, nested mint, same-transaction policy drift and serialization rejection tested. FK audit 0 missing indexes; module isolation 0 refs; targeted PHPStan 0; Pint passed. SQLite migration compatibility 1/6 passed; one PostgreSQL-only buyer test skipped, normalized payment-reference index preserved.

Synthetic aggregate query counter (no SQL parameters logged) on the same automatic preparation: before 1,091 queries / 709 ms; after 373 / 204 ms; exact combined candidate 375 / 215 ms. Test bound <450 queries. These are local synthetic measurements, not remote production latency claims. No live provider, keys or external network used. No UI files touched.

## Remaining

The buyer request worker must call the protected top-level preparation API and hand the returned reservation to the existing canonical dispatcher; this is a separate buyer request lane. No live mode, production enablement, public webhook or DNS/deployment changes. Explicit approved operational configuration and real staging remain required.
