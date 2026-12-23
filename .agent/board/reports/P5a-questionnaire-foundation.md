# P5a · Individual questionnaire launch and immutable answers

## What changed

- Explicit questionnaire cycles distinct from legacy annual appraisal cycles; manager-only, date-bounded and idempotent creation. Legacy annual creation continues on its original workflow.
- Tenant-scoped launch, subject, reviewer and final answer records. Confirmed latest roster and frozen published template determine the batch and assignments. Current account eligibility is rechecked, duplicate subjects are rejected, and exact retries do not create another launch. Employee, team, unit and organization subject identities are typed at the database level; this slice launches individuals only.
- Reviewers submit once while the assigned cycle remains open. Server validates required and optional answers, explicit N/A reason, numeric bounds, single/multiple choice, short and structured rich text. No client grades or rubric scores accepted; no questionnaire contents in audit. Published definitions are loaded from the launch snapshot, never from caller payload.

## Verification

- Actual SQLite and PostgreSQL 17 focused suite: 3 tests, 37 assertions each. Covers canonical answer validation, 3-person frozen batch, same-roster retry, duplicate batch, separate workflow, denied/suspended actor, changed template, closed/duplicate submission, private answer excluded from audit. PHPStan zero; touched Pint clean.
- No UI or HTTP launch/submission exposed in this slice. Exact hosted CI and independent source review still required.

## Remaining

Collective launch, reviewer reassignment, scoped workbench and actual role-based desktop/mobile walkthrough. P6 weighted scores/human moderation, P7 matrix, P8 calendar and M0–M6 remain. No production action or automatic employment decision.
