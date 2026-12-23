# P5e — Reviewer reassignment and concurrent launch acceptance

## Delivered

An authorized manager can replace an eligible reviewer before submission, with a required reason and optimistic revision. The previous assignment is recorded in the append-only history before the current seat is updated under lock; a submitted seat cannot be replaced. Current verified membership and role scope are checked before the write. The former reviewer no longer has access, and a collective representative must still belong to the applicable group. Manager pages show scoped assignment and reassignment history, not private questionnaire responses. Validation does not flash private reasons.

## Verification

- Root actual SQLite and disposable PostgreSQL 17: 10 tests, 202 assertions each. Whole PHPStan zero, touched Pint, npm check 852 formatted/436 lint, TypeScript and production SSR build passed.
- Actual two-process PostgreSQL harness observed both workers waiting for locks. Same confirmation: both received launch ID 1, one launch/target/assignment. Competing confirmation for same subject: one launch ID 2, one validation rejection, one launch/target/assignment.
- Fresh synthetic local Chromium: English desktop creates, confirms, launches and reassigns with reason; former reviewer receives 404 on the old URL; successor French dark 390 opens and submits rich text. No JS errors or overflow.
- Independent source review confirmed that verified-account rejection preserves the original seat and history. Exact hosted CI remains required.

## Remaining

Full all-question-types and all-scopes browser walkthrough, grading/moderation and result release, and deployment checks remain. No unsolicited reviewer email, provider delivery, production data, or employment decision.
