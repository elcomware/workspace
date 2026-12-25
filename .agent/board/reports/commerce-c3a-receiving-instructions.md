# C3a · Finance-approved receiving instructions

## What I did

Added seller/legal-entity, currency, jurisdiction and method scoped, versioned receiving instructions for bank transfer and mobile money. Finance author requests an independent designated Access-manager review; the protected approval binds immutable instruction content, including ciphertext. Only the named eligible reviewer can see the raw identifier during that pending review, and that access is audited. No credentials, PINs, stored payment card data or real receiving coordinates are permitted in the fixture.

The Finance Banking workspace includes compact expandable method management, a shared native form dialog, masked versions, review and revoke controls, localized English/French messages, and effective dates. An organization/legal-entity change resets local panel state. The neutral Finance contract only returns approved, currently effective, independently bound and still operationally mapped versions, with masked identifier and metadata. It returns null for unavailable, invalid, ambiguous, expired or revoked instructions.

No public routes, order claim, invoice, settlement, provider operation, or access release have been added.

## Checks

- SQLite targeted feature tests: 4 passed, 56 assertions after the final response-type assertion.
- Actual isolated PostgreSQL 17.12: same targeted 4 passed, 56 assertions; `php artisan db:index-audit`: Missing foreign-key indexes: 0. No owner DB was accessed.
- Browser assets: `npm run build:ssr` succeeded. `php artisan wayfinder:generate --with-form`; `npm run types:check` completed without errors.
- `npm run check`: 1290 files correctly formatted; 543 files linted, no warnings/errors before this report addition.
- Initial hosted checkpoint a9794590 run 51726512481 diagnosed one PHPStan test-only response body type error. Explicitly asserted string content before checking privacy. Local whole PHPStan rerun was OOM-killed by this shared sandbox; hosted exact final head remains independent gate. No workflow or lockfiles altered.

Tests verify encryption at rest, only named reviewer disclosure, no validation session flash, no-store list/review, independent review, optimistic concurrency, overlapping-period refusal, invalid ledger/currency rejection, foreign tenant isolation, both methods, masks, expiry, revoke and no payment or ledger side effect.

## Screenshots

Actual Chromium workflow on a local isolated synthetic SQLite tenant (not a monetary settlement environment): Finance officer opened Banking, created a version, got a masked pending row. An independent Access reviewer logged in separately, verified and approved the version. Masked approved row and revoke action displayed. Browser page errors: 0; document overflow: false at 1440 and 390.

- Blank form: Library `libfile_fde3_f-e71b938a26748191ac2bc769ffb32504_af15f6f097d88191962835064756b0fe`.
- Masked pending: Library `libfile_fde3_f-330f6b75f7f88191b22eb0bbfc26c74e_af15f6f097d88191962835064756b0fe`.
- Masked approved: Library `libfile_fde3_f-b5413e38dd6c81918db4e95135b29b6f_af15f6f097d88191962835064756b0fe`.
- 390px approved: Library `libfile_fde3_f-126b5671a53481918ba6da57a3f9851d_af15f6f097d88191962835064756b0fe`.

Visual evidence is English light. French/dark visual matrix not claimed; translations and shared tokens are included.

## Self-review against the guide

Compact existing Finance panel and shared Combobox/Button/native modal; no global CSS or shell changes. No module-to-module runtime references. Authenticated Finance requests are bounded and entity-scoped; raw disclosure is one protected pending review endpoint with no-store response and audit. No raw coordinate in list, neutral contract, validation messages, audit or session flash. Reviewer credentials and actual payment are never requested.

## Data

Additive `2026_12_25_043000_create_receiving_instruction_versions.php`. Destination/routing encrypted at rest using application key, hidden from model serialization. Independent approval references a cryptographic binding; old versions are retained; revoked versions no longer resolve. Existing accounts, payments and journals unchanged. No production setup or migration run. Existing application must not be relied on to honour new version approvals once activated; keep this change disabled for public payment until C3b and later gates.

## Speed

List is deferred until expanded, 20 records plus next cursor and bounded choices, no repeated broad global fetch; method/region lookup is isolated and cancellable. Neutral read only for exact tenant/seller/method/currency/jurisdiction/date derives one approved version and current ledger/approval checks. Configuration writes lock owner/ledger/entity and avoid creating financial entries. Fresh scratch FK index audit returned zero missing.

## Questions and gaps

- Production needs an independently validated existing seller-specific receiving bank/wallet-to-ledger mapping, including matching masked destination, currency, active postable debit asset ledger and no ambiguous mapping. Existing account creation/setup remains distinct; method is unavailable until valid configuration is present. Do not invent bank details, real accounts, routing or rate/tax configuration.
- C3b must supply order-to-invoice link and authorized manual claim/review using immutable accepted order snapshot; approved receiving instructions are not evidence of payment. Any customer-visible raw instructions require a distinct authenticated, order-specific disclosure boundary. The neutral contract deliberately exposes only masked data.
- Provider capture is a separately approved Finance settlement path; no provider attempts, money movement, payment acknowledgement, automatic entitlements, public checkout or deployment in C3a. Finance verifies actual receipt via C2 authoritative matched posted evidence, not screenshot or unverified provider callback.
