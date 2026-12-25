# C3 — Exclude manual settlement during unresolved hosted checkout

## Scope

A durable checkout dispatch witness and manual receipt settlement now share the exact organization lock. Real matched statement data can still be submitted, protected and inspected as pending evidence; independent approval cannot allocate it while an online checkout has an unresolved or nonreserved claim. No provider status is inferred, no bank entry or matching record is erased, and rejecting an incorrect attribution does not return money. The final verified-bank and allocation boundaries also refuse new order settlement while blocked, protecting against bypass of the review service. Existing verified historical receipt replays/read evidence and unrelated legacy invoice paths retain their existing semantics. The designated protected-review dialog explicitly disables approval and explains the hold, without exposing payer evidence in ordinary props.

## Verification

- RED on exact C6b2a claim dependency: actual durable host claim incorrectly permitted subsequent manual approval; fixed.
- Synthetic PostgreSQL 17 on exact #442 combined head a686f7f0 plus this task-only delta: **22 passed / 500 assertions** across held evidence, approved manual-first case, hosted claim, receipt screen, existing billing and commercial income mapping. Index audit found one unrelated candidate-base `commerce_guest_challenges.registered_user_id` FK index missing; reported to owning lane without modification.
- Separate actual two-session PG test: **1 passed / 34 assertions**. Distinct backend PIDs; manual submit times out with `55P03` while an actual claim transaction holds the organization lock, then records pending after commit; reverse ordering blocks claim while manual pending submission holds the lock, then claim denies and manual allocation succeeds. No provider network or real funds.
- Source evidence, bank match and posted journal remain intact, with zero payment/allocation after the in-flight case. Only actual source-verified manual-first case settles its partial amount; stale full-amount slot cannot be claimed.

## Limits

No new provider transport, capture, refund, cancellation or automatic release. Pending evidence is not settlement, and an overpayment, unbound or disputed source still requires explicit Finance reconciliation rather than a guessed allocation. Current staff-selected manual review remains fixed-service only; buyer-authenticated digital manual claims require their own later workflow. No production or provider activation. The view change was verified by protected endpoint and frontend checks; no new browser screenshot is claimed.
