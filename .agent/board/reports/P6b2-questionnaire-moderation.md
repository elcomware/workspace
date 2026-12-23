# P6b.2 · Immutable questionnaire moderation evidence

## Delivered

Internal manager-authorized moderation records pin the exact cycle, launch, target, template, policy, reviewed seat/submission and reassignment identity. Human rubric selections are explicit. Exact rational axes, not rounded display scores, determine grading. Corrections append with a stale-version guard; submissions remain untouched. First moderation locks the cycle/template policy for fair comparisons; new cycles can use different policy versions. Database constraints reject cross-cycle/template policy substitutions.

## Verification

Red tests covered missing moderation action, mid-cohort policy change, and forged composite identities. Green SQLite and PostgreSQL 17 each 8 tests, 74 assertions, full PHPStan and Pint. Two actual independent PostgreSQL workers, blocked at the held cycle lock: first save one winner/one stale/version 1/audit 1; correction one winner/one stale/version 2/audit 2; unchanged prior snapshot and single original submission. Verified rounded 66.666667 display does not meet an exact 66.666667 lower grade boundary when the true score is 200/3. Foreign target, wrong cycle/template, non-manager, missing evidence, stale submission, invalid rubric, NUL reason, and immutable update denied.

## Limits

No HTTP or public result exposure; this is an internal moderated snapshot, not a released result, acknowledgement, comparative classification or nine-box placement. Independent review and hosted CI are required before merge.
