# C3b · Exact order bill and independently reviewed payer association

## What I did

Finance can bind one canonical accepted Sales order to one existing issued, reviewed frozen invoice. The writer locks the organization, verifies global Finance permission, checks active seller, buyer account, exact currency and accepted commercial net/tax/gross/rate/quantity, invoice issue date, accepted line and immutable offer ID, protected reviewed tax evidence, original draft fingerprint, exact policy source and compatible half-up ISO minor precision. Unique order/invoice constraints and exact composite key prevent a second binding. No generic legacy invoice or unsupported precision; no invoice issuance, extra journal or payment from binding.

Added protected internal manual receipt review. Finance requests review of an existing matched posted bank transaction and records payer identity and a corroborating independent document reference. Only the separately designated eligible Access reviewer sees those encrypted fields, exact order/buyer/invoice and actual statement reference/date; reviewer checks the independent source and chooses approve or reject. Ambiguous or changed source remains pending and holds collection. Approval and C2 verified bank receipt/allocation are one transaction; any failure rolls back the approval. No payment from proof alone, generic paid state or amount match. Rejected source is retained without payment; re-use/correction requires separate Finance review policy.

Generic legacy receipt recording, direct C2 verify and direct allocation cannot settle bound order invoices without this exact protected association. C2 also now holds a transaction-locked permission witness, not just permission checks. Neutral `OrderBilling::find`/transaction-only `lock` return exact collectible/settled only if the binding and all actual allocations, independently approved claims and C2 receipt sources reconcile. Anything unverified, pending or inconsistent returns null, not an inferred unpaid invoice. No provider, customer route, personal data, credential, claim upload, checkout or access release.

## Checks

- RED: new protected case on real PostgreSQL reproduced generic C2 verification accepting a bound order before corroborated payer review (`ValidationException not thrown`).
- GREEN: exact merged-base PostgreSQL 17.12 C2 + C3a + C3b targeted suite 15/15, 192 assertions. Full review covers two exact payments 600 + 526 = 1126 (XOF 0 minor decimals), partial/settled status, stale statement rejection, self-review refusal, generic receipt refusal, legacy/unverified allocation refusal, exact frozen tax mismatch, wrong tenant, idempotent order link and source replay refusal. FK missing indexes: 0.
- Initial SQLite C3b targeted 1 passed, 5 assertions, remaining PG-only exact tests skipped, not silently simulated. Exact latest hosted gate independent.
- Target PHPStan checked receipt authority/services, fixture, test and earlier binding files: 0 errors after real value/type checks. Module isolation 0 refs; canonical catalogue union EN/FR 6019 keys consistent on current main merge.
- C3b checkpoint `444147b1` hosted green before final edge/concurrency/optimization changes. Final exact-head CI is required, not inferred. No workflow or lock edits.

### Actual concurrent role revocation

Official PostgreSQL 17.12, fresh scratch `c2_settlement_race_permission`, run `php scripts/agent/rehearse-settlement-race.php permission-prepare`, hold synthetic bank row while starting `permission-worker`, then actual Access `permission-revoke`. Both transactions waiting verified:

```
settlement_permission_worker|Lock|select * from "bank_accounts" ...
settlement_permission_revoke|Lock|update "role_assignments" set "ends" = ...
{"verified_payment":1}
{"role_revoked":true}
{"permission_refused":true}
{"receipt_count":1,"allocation_count":1,"journal_count":1,"permission_after":false}
```

The worker held its witnessed permission until committing, revoker completed afterwards, and a subsequent worker was refused. No real records used.

## Screenshots

Not applicable for this backend-only C3b authority. Finance UI/controller presentation handled in a separate coordinated branch, not represented as completed here.

## Self-review against the guide

No module imports Sales implementation; neutral contracts use accepted order ID and exact immutable terms. No CSS or shell changes. Bilingual plain validation. Audit records only scoped IDs and event; protected review data encrypted and withheld from serialization. No account credentials or official rates invented. The tax fixture creates genuinely accepted synthetic order and protected reviewed application, then a synthetic existing frozen issued record; it does not claim the application can yet issue that invoice in this lane.

## Data

Additive migrations `2026_12_26_000230_create_order_invoice_bindings.php` and `2026_12_26_000231_create_order_receipt_reviews.php`. Tenant-scoped unique order/invoice/source keys, exact triple binding key, all FK indexes, encrypted payer and document reference, append-only review with status decision. Opaque Sales identity re-resolved through core contract so optional Sales module can fail closed. Downgrade refuses populated bindings/reviews; do not use old binaries after activation because they lack bound-order settlement guard. Fresh isolated migration and index audit passed; no owner DB changed. No duplicate invoice revenue or journal created.

## Speed

Source-match/reversal evidence batched in one scoped join for the selected order, allocations/payments and approved reviews retrieved in bounded batches. A maximum 100 independently reviewed receipts per order keeps verification bounded; a further receipt requires separate Finance review rather than losing authority to an unbounded calculation. Protected approval state independently revalidated for each approved receipt; no repeated broad workspace fetch, no N+1 source queries or per-row dashboard calls intended. The neutral lock holds organization, binding and invoice until caller transaction ends; future C6 attempts and C3 manual claims must share that exclusion before any dispatch.

## Questions and gaps

C3c must create/issue one exact compatible invoice from accepted terms, reviewed Finance tax policy and existing numbering/frozen source evidence. Existing generic project draft flow does not establish this authority. No public collection, provider confirmation, refund correction, entitlement or live payment enabled by C3b. Staff-selected payer association is limited to service fulfilment in current fixed-request order path; digital orders require a future buyer-authenticated claim (reviewer may then corroborate exact source), not invented staff claimant. Preserve generic invoice linkage and canonical order ID. No online source guessed. Real payment provider capture and independent payout reconciliation require distinct approved policy. C6 reservation must not imply collection without fresh current state and coordinated claim/attempt exclusion.
