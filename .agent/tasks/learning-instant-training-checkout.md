# Native self-paced instant checkout — engineering boundary and staged plan

Existing accurate behavior: Catalogue has reviewed fixed-request training policies; Sales owns accepted orders; Finance owns settlement and hosted checkout; Learning PaidLearningSeats holds capacity and verifies exact buyer/participant/settlement before manual claim. This path is not yet a self-service provider checkout. Finance BuyerCheckoutEligibility correctly requires digital origin and concrete digital release/capability preflights; do not remove those checks to make training "look" instant.

## C9a — reviewed course buyer intent and accepted order

- Preserve fixed-request commercial terms and the current native offering/release/purchase policy linkage. Build dedicated verified training consent proof for a signed-in email-verified buyer, chosen participant (self or separately verified account), exact seller/price/tax/currency/terms/publication, date/locale, offering and reviewed release. No amount/terms/offer authority from browser fields. Reuse Sales accepted order creation behind typed neutral contracts instead of impersonating staff or treating training as a download. Add explicit typed origin/purpose. Idempotent replay on the same buyer consent only; foreign or stale facts fail closed. Existing digital acceptance behavior and fixed requests unchanged.
- Atomic reserve then accept: ensure exact accepted order and seat hold use same tenant/seller/release, participant fingerprint and immutable consent; no charge request for waitlist/expired hold. Avoid deadlock by following organization -> commercial order -> offering -> seat lock order already used and verify PostgreSQL concurrent final seat.

## C9b — Finance evidence adapter (not a provider adapter)

- Generalize the purpose-specific Finance preflight into discriminated evidence: existing exact digital proof unchanged; training proof includes reviewed native offering/release/id, exact accepted line, current active seat hold/expiry and participant fingerprint. Persist the immutable purpose-specific evidence at reservation/dispatch/release/confirmation boundary. Fresh rechecks before dispatch and one server-owned redirect. Automatic policy independently reviewed for training and provider configuration sandbox only. Do not relax existing holds, amount, seller/account/currency validation or duplicate capture rules. Provider HostedCheckout/CheckoutRequest stays neutral; no hard-coded PayDunya outside Integrations.
- When payment settles after expiry/revocation/hold mismatch, preserve verified finance record and route to review/refund; never grant merely because provider says "paid". Existing capture/reconciliation and order settlement authority remain the only money source.

## C9c — learner fulfilment and portal

- Self-payer with exact verified participant fingerprint can claim seat upon authoritative settlement with idempotent grant receipt; a purchaser buying for another gets separate private participant claim, never course content or grade by default. No active account until explicit existing identity checks. One client portal, different product/learning tabs only where entitlements exist.
- Real buyer journey: select priced reviewed self-paced course, consent to exact reviewed commercial terms and participant, hold, fake provider checkout with existing sandbox transport, authoritative finance capture, receipt, native lesson access. Test zero provider calls on stale price/waitlist/expired hold, replay, foreign tenant/payment mismatch, late settlement and independent course access expiration/retained certificate. No actual charge/email/deploy.

## C9d — approval and proof

- Staff and client preview screenshots from actual synthetic catalogue, course and paid journey in EN/FR desktop/mobile/light/dark; scoped operations report. No live PayDunya credentials, commercial prices, or new financial defaults; provider activation/staging separate.
