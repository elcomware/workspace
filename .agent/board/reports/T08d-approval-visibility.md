## What I did

Restricted the existing Access approval queue to the authenticated requester, assigned approvers and a verified active member holding an explicit organization-wide `access.manage` grant. The database filters before reading the approval subjects, reasons and records. Merely belonging to the workspace or having a unit role, request permission or audit permission no longer loads the private queue.

- `Modules/Access/app/Queries/AccessDashboardData.php`: tenant-scoped requester/participant condition, with existing explicit organization-wide controls permission as the only bypass. Step eager loading independently retains tenant scope.
- `Modules/Access/tests/Feature/ApprovalVisibilityTest.php`: actual Access HTML/Inertia props for ordinary requester-capable members, unit managers, auditors, requesters, assigned approvers, full control admins and unrelated organizations.

## Checks

| Check                                                  | Command                                                                                                                                                             | Real final output line                                                                       |
| ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Red SQLite prior to fix                                | `vendor/bin/pest Modules/Access/tests/Feature/ApprovalVisibilityTest.php`                                                                                           | `Property [approvals] does not have the expected size.` (both cases reproduce)               |
| SQLite focused                                         | `vendor/bin/pest Modules/Access/tests/Feature/{ApprovalVisibilityTest,TerminalApprovalTest}.php tests/Feature/Workspace/Access/ControlsEvidenceTest.php`, in-memory | `{"tool":"pest","result":"passed","tests":7,"passed":7,"assertions":202,"duration_ms":3157}` |
| PostgreSQL 17 focused                                  | Same test command, disposable PostgreSQL cluster                                                                                                                    | `{"tool":"pest","result":"passed","tests":7,"passed":7,"assertions":202,"duration_ms":4115}` |
| Scoped PHPStan                                         | `vendor/bin/phpstan analyse --no-progress Modules/Access/{app/Queries/AccessDashboardData.php,tests/Feature/ApprovalVisibilityTest.php}`                            | `{"tool":"phpstan","result":"passed","errors":0}`                                            |
| Scoped Pint                                            | `vendor/bin/pint --test Modules/Access/{app/Queries/AccessDashboardData.php,tests/Feature/ApprovalVisibilityTest.php}`                                              | `{"tool":"pint","result":"passed"}`                                                          |
| Browser, all-project PHP/TS/CSS, media and index gates | No UI or schema changes; deferred to integration                                                                                                                    | No whole-repository pass or visual/browser claim.                                            |

## Screenshots

None. Feature tests assert the actual Access HTML boot payload and Inertia properties.

## Self-review against the guide

One scope: the approval queue. The existing explicit audit viewer role and audit event payload remain unchanged; the audit stream may carry an existing request subject, but not newly expose the private approval queue or the approver reason. No control endorsement, review-state or permission model changes beyond the queue read boundary.

## Data

No migration, seeder, communication or owner data touched. Tests used only fictional participants and approval texts on transient SQLite and PostgreSQL databases.

## Speed

One scoped request query and scoped step eager load; predicate uses the preexisting tenant/requester and tenant/approver relationships. No new query per approval, index, background job or cache.

## Questions and gaps

No change to direct decision endpoint response semantics or the Access audit history. Participants retain existing shared work context for the steps of their requests; their own role does not let them browse unrelated requests.
