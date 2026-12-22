## What I did

Closed approval requests cannot accept decisions on leftover pending steps. Earlier valid decisions remain visible, and assigned approvers can still decide in parallel while the request is pending.

- `Modules/Access/app/Actions/DecideApprovalStep.php`: scoped locks on the current request then its actual step; lock the fresh, active tenant membership and recheck the verified account and existing authorization/terminal predicate inside the transaction. Assigned approvers need no new role.
- `Modules/Access/app/Services/AccessContext.php`: the common predicate requires a pending request. The existing Access page receives `can_decide=false` for terminal requests and does not render stale decision controls.
- `Modules/Access/tests/Feature/TerminalApprovalTest.php`: stale rejection, prior evidence, real Inertia state, request/tenant isolation and successful out-of-order approvals.

## Checks

| Check                              | Command                                                                                    | Real final output line                                                                                                                                                                                                                                                                                                                                           |
| ---------------------------------- | ------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Defect reproduction                | `vendor/bin/pest Modules/Access/tests/Feature/TerminalApprovalTest.php` before fix, SQLite | `A stale pending action must not add evidence to a rejected request.`                                                                                                                                                                                                                                                                                            |
| SQLite focused                     | `bash /workspace/shared/terminal-approval-proof/run.sh` from checkout, SQLite stage        | `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":109,"duration_ms":2611}`                                                                                                                                                                                                                                                                     |
| PostgreSQL 17 focused              | Same script, PostgreSQL stage                                                              | `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":109,"duration_ms":3493}`                                                                                                                                                                                                                                                                     |
| PostgreSQL 17 concurrent decisions | Same script, two isolated worker calls                                                     | `Observed PostgreSQL request lock wait; stale assigned approver refused after rejection committed.` `Verified rejected request, second step pending, one decision audit.` `Observed PostgreSQL request lock wait; stale assigned approver refused after membership suspension committed.` `Verified unchanged pending request and steps, no new decision audit.` |
| Scoped PHPStan                     | `vendor/bin/phpstan analyse --no-progress <three changed PHP files>`                       | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                                                                                                                                                                                                |
| Scoped Pint                        | `vendor/bin/pint --test <three changed PHP files>`                                         | `{"tool":"pint","result":"passed"}`                                                                                                                                                                                                                                                                                                                              |
| Full checks and browser            | Not run in this small backend slice                                                        | Existing HTML/Inertia response verified in feature test; no real browser screenshot or full release pass claimed.                                                                                                                                                                                                                                                |

## Screenshots

None. No UI or CSS changed; the existing UI's server-supplied action eligibility was verified through its Inertia props.

## Self-review against the guide

No invented approval sequence, compliance assessment, or historical rewrite. Terminal behavior is enforced server-side under the same request lock for all approvers. The view continues to let assigned members act only when eligible.

## Data

No migrations or seeders changed. Tests and real lock proof used synthetic data in isolated SQLite memory or a disposable PostgreSQL 17 loopback cluster. No owner database or communications used.

## Speed

Uses existing primary/scoped lookups for request and step. No cache, queue, or index changes. Overlapping decisions on one request wait on its existing parent lock intentionally.

## Questions and gaps

Participant-only approval visibility is a separate patch. This fix preserves previously recorded events; does not introduce reopen, cancel, individual step cancellation or sequential approval policy.
