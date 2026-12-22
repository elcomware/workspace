## What I did

File publication now locks the organization-scoped deliverable row, then reads the maximum revision without a lock clause. This uses the same parent lock as the delivery board's link/version writer and works when no child row exists yet.

- `Modules/Delivery/app/Actions/PublishDeliverableVersion.php`: fetch the current scoped parent in the transaction, allocate the next revision, then update the locked record. Existing file ownership, publish timestamp, audit and `in_review` behavior are unchanged.
- `tests/Feature/Workspace/Delivery/DeliverablePublicationTest.php`: test mixed file/link revisions, stale and deleted parent instances, foreign parent/file refusal, and durable audit/version state.
- The independent PostgreSQL proof preserved in the handoff runs two application processes per case, instruments `pg_stat_activity`, and checks committed rows and audit counts.

## Checks

| Check                                                                                              | Command                                                                                                                                                               | Real final output line                                                                                                                                                                                                                                                         |
| -------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Red, PostgreSQL 17                                                                                 | `bash /workspace/shared/deliverable-lock-proof/run.sh tests` before the source change                                                                                 | `ERROR: FOR UPDATE is not allowed with aggregate functions` (0 passed, 2 errors)                                                                                                                                                                                               |
| SQLite focused + Delivery workflows                                                                | `vendor/bin/pest tests/Feature/Workspace/Delivery/{DeliverablePublicationTest,DeliveryWorkflowTest}.php`, disposable SQLite memory                                    | `{"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":57,"duration_ms":2371}`                                                                                                                                                                                    |
| PostgreSQL 17 focused + Delivery workflows                                                         | Same two files, fresh local PostgreSQL cluster                                                                                                                        | `{"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":57,"duration_ms":3406}`                                                                                                                                                                                    |
| PostgreSQL 17 focused + actual concurrent calls                                                    | `bash /workspace/shared/deliverable-lock-proof/run.sh`                                                                                                                | `hold-publish vs publish: observed lock wait; holder revision 1, contender revision 2`; `hold-board vs publish: observed lock wait; holder revision 3, contender revision 4`; `Verified revisions 1,2,3,4, 3 publication audits and 1 board audit, one deliverable in review.` |
| PHPStan (exact touched production and test paths)                                                  | `vendor/bin/phpstan analyse --no-progress Modules/Delivery/app/Actions/PublishDeliverableVersion.php tests/Feature/Workspace/Delivery/DeliverablePublicationTest.php` | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                                                                                                              |
| Pint (exact touched paths)                                                                         | `vendor/bin/pint --test Modules/Delivery/app/Actions/PublishDeliverableVersion.php tests/Feature/Workspace/Delivery/DeliverablePublicationTest.php`                   | `{"tool":"pint","result":"passed"}`                                                                                                                                                                                                                                            |
| Whole repository Pest, PHPStan and Pint; TypeScript; vp; xmod; tokenize; media doctor; index audit | Not run in this scoped slice                                                                                                                                          | No full-suite pass claimed. No changed CSS or TypeScript.                                                                                                                                                                                                                      |
| Fresh schema and migration                                                                         | Disposable PostgreSQL migration in the concurrency runner. No owner database command.                                                                                 | Succeeded before both concurrency scenarios; not an owner installation certification.                                                                                                                                                                                          |

## Screenshots

None. No interface changed.

## Self-review against the guide

Tenant scope is applied on the record actually locked. Both child allocation and parent status update occur in the existing transaction. The production action still performs the established Media contract ownership check; the database unique constraint remains the last defense. No status-policy or shared-app changes.

## Data

No schema or seeder changes. No owner development/staging/production data accessed. Fresh PostgreSQL 17 loopback clusters and in-memory SQLite used only synthetic rows, and the script cleaned up its disposable storage.

## Speed

Uses the existing parent primary key and existing unique child (organization, deliverable, revision) index. A request adds one scoped parent read/lock; concurrent writes to that parent wait intentionally. No caches, queues, indexes or external reads were added. Whole-screen query counts were not measured.

## Questions and gaps

This fix does not redesign board title matching for two simultaneous requests that both create a brand-new, same-title deliverable; the proof concerns revisions for an existing parent. The portal approval policy and existing upload eligibility policy were not changed. No live publish or browser walkthrough was performed.
