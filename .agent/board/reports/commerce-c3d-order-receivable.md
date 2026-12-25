# C3d — Actual independently reviewed order receivable posting

## Scope

A protected independent configuration review pins the seller, exact reviewed tax activation and fiscal window, currency, receivable, operating revenue and applicable VAT liability account. Only active, postable existing chart roles are eligible. No accounts, rates or official filing claims are invented. A separate authorized Finance action creates one actual sales journal from the immutable, independently reviewed accepted order invoice, using existing fiscal-period, numbering and monetary controls. The journal link has its own immutable scoped evidence; it never marks the invoice paid or creates cash.

## Verification

- Synthetic PostgreSQL 17: **13 passed / 196 assertions** across reviewed receivable, exact issuance and order billing; zero missing foreign-key indexes.
- Actual synthetic debit receivable 1126; credits revenue 1001 and VAT 125; zero bank/cash, one journal, no payment. Billing activity amounts remain 1126 before/after actual posting without a duplicated synthetic revenue row; ordinary BillingLedger and invoice lists use the frozen issued order amounts, not the legacy zero line tax rate.
- Independent authorization, cash account and self-review rejection, pending mapping, closed fiscal period rollback, identical replay, protected reversal and retained history after policy revocation, tampered mapping denial, populated down refusal.
- Supported actual writer requires PostgreSQL. SQLite disabled path tested, positive path intentionally skipped. No production data or real payment.

## Limits and next work

`FINANCE_REVIEWED_ORDER_RECEIVABLE_ENABLED` defaults false. No operator/public endpoint, automatic issuance actor, tax or legal claim, provider transaction, payout, refund or entitlement. This slice requires existing approved chart roles; accounting review must verify appropriate revenue classification for each commercial model before enabling. New postings refuse pre-existing receipt allocations or legacy journal bindings: reconciliation is explicit, not guessed. Historical journals and protected policy evidence are retained on rollback. Actual capture requires a matching verified receivable witness plus approved clearing policy and durable independently verified provider proof; capture remains disabled until those separate gates are complete.
