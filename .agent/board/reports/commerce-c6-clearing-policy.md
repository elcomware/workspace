# C6 — Independent provider clearing configuration

## Scope

A reviewed, versioned seller/provider/merchant/mode/currency clearing policy establishes the Finance authority for a future verified provider capture. It selects only an existing eligible unused custom asset account and the seller's existing receivable account. Independent protected approval assigns the permanent provider-clearing classification; revocation closes future eligibility without rewriting historical classification. Exact identity, effective interval, approval instant, mapping, tenant scope and transaction lock are required. No accounts are created automatically.

## Verification

- Synthetic PostgreSQL 17: provider clearing and chart tests **10 passed / 78 assertions**; missing foreign-key indexes **0**.
- SQLite: **2 passed / 28 assertions**, one PostgreSQL-only test skipped (the authority intentionally refuses unsupported databases).
- Exact context, independent reviewer, timing, revocation, overlap, prior use, intervening use, and unapproved role-label denial exercised.
- Actual synthetic posted journals show 100 in provider clearing / zero cash before payout, then zero clearing / 100 cash after bank payout. Activity projection also separates clearing from cash and retains current assets.
- `node --experimental-strip-types scripts/agent/check-provider-clearing-projection.mjs` passed; targeted PHPStan, frontend type/check, token and module isolation checks passed.

## Production limits

`FINANCE_PROVIDER_CAPTURE_ENABLED` defaults false. The policy is not payment evidence, not a capture or payout adapter, creates no order payment, and makes no real provider call. Configuration has no public display or operator route in this slice. Approved chart mapping must be provided by Finance; not a tax or statutory accounting certification. Actual capture remains gated by independently reviewed exact receivable posting, durable verified provider proof, dispute/hold checks, manual-path exclusion, and an idempotent authorized posting implementation. No deployment, real funds, or credentials.
