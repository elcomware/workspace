# P9c.4 · Immutable closed-year company publication

## Delivered

An internal authorized publication command releases a closed calendar-year score only with the current immutable rules, full recorded/current selected annual anchor coverage, all configured evidence, explicit reason and exact predecessor. Corrections append; earlier snapshots and their numeric facts are never recomputed. The snapshot records transaction-time evidence, not a claim of latest data at commit.

PostgreSQL repeatable-read capture plus a positive locked permission witness (verified user, active membership, organization-wide permission assignment and pivot) and a shared rules/publication generation update ensure consistent evidence and reject stale rules or concurrent release. Final authorization checks exclusive grant expiry. Bounded lock and statement timeouts fail closed. Evidence excludes private notes and actor details; the audit records the action, accountable actor and scoped IDs without private reason or numeric payload.

## Verification

SQLite and PostgreSQL 17 each 3 focused tests, 70 assertions; full PHPStan and Pint. A synthetic prior year publishes score 50.00; a corrected 100.00 appends while the old snapshot stays 50.00. Missing data, open year, nested transaction, unauthorized role, invalid reason, stale prior/rules, newly omitted anchor and attempted rewrite denied. Targeted company migrations down/up verified on SQLite and PG.

Standalone PostgreSQL harness on an empty explicitly named disposable database completed all seven real concurrent scenarios. Revocation of member, verified user, role assignment and permission pivot denied each blocked publisher; competing publishers one winner and stale; concurrently newer rules rejected; live purpose measurement changed to 100.000000 while publication retained 12.500000 / score 50.00, and a revoker waited for the positive witness before commit. Subsequent revoked publish denied.

## Limits

No web route or UI; no live company publication, provider call or deployment. A pre-existing unrelated full SQLite rollback failure in 2026_12_25_000022_link_review_roster_revisions.php reports named foreign-key drops unsupported; this slice verifies its own two related down/up migrations and leaves the other migration for separate maintenance.
