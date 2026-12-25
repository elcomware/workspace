# C2 · Exact Finance settlement foundation

## What I did

Replaced tolerance-based invoice allocation with checked positive NUMERIC(20,4) decimal strings and BCMath. Legacy receipt recording keeps manual semantics; the new internal Finance-only bank receipt verification uses a previously matched, posted bank debit and opposite configured trade-receivables credit without creating another journal entry.

- `AllocatePayment` locks payment and invoice, checks exact balances, status, account, currency and legal entity, uses frozen reviewed invoice totals when present, and never marks a remaining 0.0001 as paid.
- `RecordInvoicePayment` serializes legacy receipt reference lookup and generation; an exact replay returns the original payment while a conflicting reference requires review. Unreferenced legacy payments are not idempotent authority. Controller passes the decimal string.
- `VerifyBankReceipt` is internal, Finance permission and verified-email gated, PostgreSQL-only, and requires authoritative bank match, positive amount, correct merchant entity, currency, account, receipt date and approved precision. Repeated verified bank transaction returns the same payment; a conflicting invoice, mismatched amount, reversal, legacy receipt conflict, or unmatched evidence is refused. A verified receipt cannot be unmatched or generically reversed; refund/dispute correction remains C5.
- Existing ledger posting and invoice issuance policies are unchanged. No new payment route, public checkout, claim, refund, provider capture, entitlement, or order billing link is activated. Only future C3 may consume this authority under the accepted order/invoice snapshot and reviewer flow.
- Added bilingual Finance errors in canonical catalogues and regenerated EN/FR. Added targeted regression and guarded standalone PostgreSQL race rehearsal.

## Checks

| Check                                                            | Command                                                                                                                      | Real final output                                                                                                |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Whole Pest (source candidate 0ccdcf4, before six-test expansion) | `php vendor/bin/pest --parallel --processes=3` with scratch-only PHP 8.4 memory limit                                        | `{"tool":"pest","result":"passed","tests":857,"passed":832,"assertions":19540,"duration_ms":88277,"skipped":25}` |
| Final targeted SQLite                                            | `php vendor/bin/pest Modules/Finance/tests/Feature/VerifiedSettlementIntegrityTest.php`                                      | `{"tool":"pest","result":"passed","tests":6,"passed":4,"assertions":34,"duration_ms":2486,"skipped":2}`          |
| Final targeted PostgreSQL 17.12                                  | Same command on fresh `c2_settlement_test4` scratch DB                                                                       | `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":67,"duration_ms":5088}`                      |
| Types                                                            | `npm run types:check`                                                                                                        | `tsc --noEmit`, exit 0                                                                                           |
| PHPStan                                                          | `php vendor/bin/phpstan analyse --memory-limit=2G`                                                                           | `{"tool":"phpstan","result":"passed","errors":0}`                                                                |
| Pint                                                             | `php vendor/bin/pint --test`                                                                                                 | `{"tool":"pint","result":"passed"}`; latest test also formatted                                                  |
| Frontend                                                         | `npm run build:ssr` and `npm run check`                                                                                      | `✓ built in 3.00s`; All 1268 files are correctly formatted; Found no warnings or lint errors in 534 files        |
| xmod                                                             | `php scripts/agent/xmod.php`                                                                                                 | `0 refs`                                                                                                         |
| Tokens                                                           | `python3 scripts/agent/tokenize.py`                                                                                          | `TOTAL {} dry run`                                                                                               |
| Translations                                                     | `php scripts/agent/build-translation-catalogues.php --check`                                                                 | `en: 5784 translation keys`; `fr: 5784 translation keys`; Translation catalogues are consistent.                 |
| Fresh scratch PG                                                 | `php artisan migrate --seed --force` in confirmed new scratch `c2_settlement_freshcheck`, then `php artisan migrate --force` | seed command exit 0 (existing Reporting no-seeder warning); `Nothing to migrate.`                                |
| Media                                                            | `php artisan media:doctor` on scratch PG                                                                                     | `Media storage is healthy.`                                                                                      |
| Index audit                                                      | `php artisan db:index-audit` on scratch PG                                                                                   | `Missing foreign-key indexes: 0`                                                                                 |
| Existing owner DB                                                | Do not run migrations on `elcomware`                                                                                         | Not tried; no permission to access owner database, no production changes.                                        |

The first local wide-suite attempt ran into the default 128 MB PHP worker memory cap, not an application assertion. A scratch-only higher limit and three workers completed successfully; hosted CI remains the independent exact-head gate. The first PostgreSQL migration rehearsal caught a GROUP BY error; corrected by selecting literal 1, confirmed on fresh PostgreSQL and seeded reinstall. No workflow or lock-file modification.

**Concurrent real PostgreSQL proof.** Official PostgreSQL 17.12, scratch DB `c2_settlement_race_one`. After migrate, `php scripts/agent/rehearse-settlement-race.php prepare`; run two simultaneous `verified` workers followed by two `legacy` workers, then `verify`. Held the fixture tenant lock temporarily to prove both workers had actual contention, observing two lock-waiting workers for each pair.

```
verified waiting workers: 2
{"verified_payment":1,"reference":"RCT-2026-00001"}
{"verified_payment":1,"reference":"RCT-2026-00001"}
legacy waiting workers: 2
{"legacy_payment":2,"reference":"RCT-2026-00002"}
{"legacy_payment":2,"reference":"RCT-2026-00002"}
{"counts":{"payments":2,"allocations":2,"journal_entries":1,"verified_receipts":1},"verified_receipt":1,"verified_paid":"40.0000","verified_invoice":"partially_paid","legacy_invoice":"partially_paid"}
```

Targeted PostgreSQL verifies the full paid transition only after two independent matched receipts, refuses source replay against another invoice, checks near-NUMERIC-limit exact values and one-unit remainder, blocks verified overpayment and destructive unmatching/reversal, denies wrong account/currency/amount/unmatched/unauthorized actors, and refuses ambiguous historical references without editing existing rows. SQLite explicitly refuses new verified authority (its storage is not fixed-precision NUMERIC); legacy low-value tests run there.

## Screenshots

Not applicable: backend-only prerequisite. No UI or public payment behavior changed. Legacy existing HTTP workflow included in whole suite.

## Self-review against the guide

No new UI, CSS, layout or design tokens. New user-facing messages bilingual and Finance-owned. No module-to-module runtime import. Tests use synthetic fixtures only. No official tax, rate, account-code or policy invented.

## Data

Additive migration `2026_12_25_040000_add_verified_receipts.php`: nullable legal entity for new payments, normalized unique free-text reference (legacy), finance-owned verified receipt record with scoped FKs and unique bank source/match/journal line/journal entry/payment identities. Historical ambiguous reference duplicates explicitly stop migration for Finance review; no deletion or silent repair. Existing payment rows retain null entity where unknown. Rollback refuses any populated verified receipt table; previous application binary must not be used for new verified receipts because it lacks reversal and verification guards. C2 exposes no route creating them, so deployment/activation and rollback policy remain separate. Owner DB untouched; fresh migrations, seeds, populated historical refusal and concurrency exercised on isolated scratch PG.

## Speed

New indexes support reference deduplication and exact FK lookups for source, matched line, entry, payment, invoice, actor and legal entity. Tenant-row serialization protects receipt identity across invoices; verified actions use exact indexed tenant/seller/bank/invoice/source locks. Legacy and verified paths use bounded queries plus only their invoice lines/allocations and relevant chart mapping. No new list endpoint, queue, cache or UI query count. Workflows never post an additional journal for a matched receipt.

## Questions and gaps

- C2 is only a Finance prerequisite, not public collection or automatic entitlement. Existing invoice issuance is not a reviewed journal posting authority. C3 must create an approved order-linked invoice from immutable accepted order amounts and seller/precision configuration; release must use a separate authoritative verified balance, never invoice status alone or an unmatched legacy receipt. Manual evidence upload by itself is not payment.
- The bank path requires independent matched receipt evidence already posted by Finance to configured trade receivables. The proposed provider-capture path is separate and must use verified capture, not wait for bank payout, with an accountant-approved clearing/receivable posting and release policy. No provider, rates, claims, token, real-money or credentials tested.
- C5 needs append-only refund/reversal/hold policy instead of bypassing verified guards. No historical corrections, settlements or payment operations on actual records. Accountant review and actual production activation separate.
