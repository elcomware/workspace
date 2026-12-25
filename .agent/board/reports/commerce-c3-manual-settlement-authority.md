# C3 — Exact manual full settlement read authority

## Scope

The verified settlement contract now resolves only an exact complete, independently verified manual bank-receipt set against a real posted reviewed receivable. Every allocation must match the protected approval, reviewer, current matched bank debit and opposite receivable credit, receipt/journal/source identity, exact amount/date/currency, and one allocation per payment. Source rows and line shapes are revalidated in bounded batches. The actual receivable account must match every verified credit. Known zero dispute holds and no unresolved hosted checkout are required. A missing/ambiguous/partial/unverified source, wrong account, changed/reversed evidence or unsupported storage returns null. Invoice status is consistency-only, never authority. The immutable evidence set is sorted deterministically, hashed without private bank/payer details, and carries the original final verified receipt's UTC timestamp and source revision count rather than retry time. Reads do not create grants, journals, receipts, payments or allocations.

## Verification

- RED: real fully verified synthetic received set returned null before authority existed. GREEN: actual two independent reviewed manual payments, 600 and 526, total 1126, exact durable second verification instant, stable evidence digest and revision across repeated reads and dismissed hold; active hold, partial, pending and foreign scope deny.
- Real PostgreSQL 17 on actual main `0091a3f3` plus this task delta: **24 passed / 552 assertions** across manual full settlement, billing, disputes, protected receipt screen, hosted claims and collision guard. Tampered journal counterpart amount, receipt line identity, same-role wrong receivable account, missing posted invoice link and changed actual invoice debit all deny. No new money or grant from the read operation.
- SQLite unsupported positive authority deliberately skipped; existing disabled-path regression **1 passed / 5 assertions**, six PG-only skips. Existing unrelated guest challenge FK index (`commerce_guest_challenges.registered_user_id`) is still reported by index audit; no Finance migration/index was changed, owning lane is addressing this separately.

## Limits

This first read implementation recognizes only the established fixed-service manual receipt-review path. Digital buyer-authenticated manual claims and trusted provider capture remain separate future evidence sources; no digital entitlement is inferred here. The later provider union must independently verify each durable source, preserve manual source strictness, and handle corrections/refunds through reviewed compensating history, not rewrite the original verified event. No provider call, real data, deployment or activation.
