# T05b · Original posted liability evidence foundation (stage 0)

## What I did

Internal PostgreSQL-only single statement for an exact scoped original posted liability credit; validate organization, entity, currency, date cutoff, appropriate current account role and absence of an effective posted reversal. Preserve four-digit decimal scale. Other stores fail closed. This is not a remaining payable balance, a supplier verification, a due date or a posting action.

## Checks

- Hosted source PR #264 ba91db7356fde2b5593d32ed4b694b733dcb998c, [run 51306160541](https://github.com/elcomware/workspace/actions/runs/51306160541): success. Pest 24 skipped, 747 passed (17032 assertions); PHPStan [OK] No errors; Pint PASS 1712 files; VP 932 formatted, 455 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy; SSR/TypeScript/fresh PG passed.
- Actual isolated PostgreSQL 1 test / 9 assertions, positive and reversal/as-at/entity/tenant/currency/account/draft negatives. SQLite unsupported 1/1 returns null. Included in integrated local 749 passed, 24 skips, 17,282 assertions.

## Screenshots

None: internal service only; no UI or HTTP exposure.

## Self-review against the guide

No accounting mutation, fictitious supplier, approval, balance, settlement, date or statutory claim. A current account role is not proof of permanent historical chart classification.

## Data

No migrations, real data or financial write. Tests use synthetic records only.

## Speed

One bounded read, no cache or automatic action.

## Questions and gaps

Stage 1 independent reviewer of declared counterparty, source-document identity and due-date evidence, immutable corrections and future refresh/settlement logic are not implemented. No user-facing feature until these requirements are reviewed and complete. Final report-only CI.
