# P1 · Auditable review roster confirmation

## Scope

Confirm the exact roster, with deliberate manager and peer assignments. Persist an append-only proposal for later cycle launch; it does not create an appraisal, grant access or send notifications.

## Implementation

- Preview fingerprint is canonical over scope, date, subject/unit IDs and manager suggestions, and the current eligible reviewer identities. Re-preview inside the confirmation transaction and reject a stale fingerprint.
- Require every scoped subject exactly once, with two distinct eligible current reviewers, neither the subject. Require a reason for an unavailable or changed manager suggestion. Reject invalid or duplicate participants, incomplete groups and other-organisation IDs. Current membership and permission are independently checked at the mutation boundary.
- Add organisation-scoped proposal and entry tables, composite tenant foreign keys, unique proposal confirmation digest and unique subject per proposal, PostgreSQL distinct-reviewer/scope constraints, and transactional audit summary. The exact same actor and canonical assignment content return the same proposal without duplicate entry or audit event. No update/delete route. The request accepts up to 1,000 subjects.
- Snapshot proposed and confirmed manager, source, peer, reason and confirmation provenance. Actual launch must revalidate current eligibility and apply cycle/template uniqueness and transaction checks.

## Verification

- Red: the preview lacked the confirmation fingerprint.
- SQLite: five preview/confirmation tests, 71 assertions. PostgreSQL: eight with both roster contracts, 101 assertions. Actual active manager override, no-account subject, explicit reason, suspended reviewer, self/duplicate reviewer, missing group member, duplicate group subject, foreign reviewer, ordinary member permission denial, access.manage-only authorisation, stale fingerprint, repeated confirmation and reversed input order. Exactly one proposal/entries plus one audit event on repeat. No appraisal or provider delivery.
- PHPStan zero errors and scoped Pint passed. Exact hosted CI and independent review required.

## Remaining

Interactive confirmation and override controls; concurrency test with independent simultaneous writers (sequential idempotence proven here); P5 launch, group cycles and template/answer snapshots. No production readiness claim.
