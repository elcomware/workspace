# C3d — Exact commercial income account scope

## Scope

A protected Finance configuration review now pins the exact accepted offer, purchase-policy publication digest, fulfilment, origin, seller, currency and fiscal tax activation. It selects only an existing active, postable class-7 operating-income credit account with an appropriate reviewed classification. The separately approved scope does not reclassify accounts or overwrite historical chart/financial records. An exact scope cannot be substituted for another publication or bypassed through the older service policy, including while a scoped policy is pending or revoked. Digital purchases never use the generic fixed-request service policy. The aggregate activity report caption now says operating revenue; detailed actual ledger accounts retain their own identities.

## Verification

- Actual synthetic PostgreSQL 17: **19 passed / 290 assertions** on integrated main bd7a401e across commercial scope, receivable, invoice issuance, order billing and provider clearing; zero missing foreign-key indexes.
- Verified synthetic digital template order: actual accepted buyer intent, issued reviewed invoice, independently approved selected nonservice class-7 account. Debit receivable 1350, credit selected revenue 1200, VAT 150, zero cash, no service revenue account or payment. Activity reports exactly 1350 once.
- Unapproved/cash account, generic-service fallback, changed account classification/publication, populated commercial down refusal. Populated v1 legacy policy, posting and journal data retain exact bytes and verification across additive migration; legacy replay returns same journal.
- SQLite disabled path: one passed, five assertions; four PostgreSQL-only positive tests skipped.

## Limits

`FINANCE_REVIEWED_ORDER_RECEIVABLE_ENABLED` remains false. No automatic account selection, Revenue policy/accountant approval, external provider call, payment, refund, entitlement or deployment. The approval names existing chart accounts; Finance must choose the appropriate operating income classification for each commercial scope, not infer official tax rules from this engineering validation. Historical service mappings retain v1 evidence; new explicit scopes use v2. No production data was used.
