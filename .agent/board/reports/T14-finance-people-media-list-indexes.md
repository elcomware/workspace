# T14: Finance, People and Media default list indexes

Three additive migrations add five named non-unique indexes. No existing
migration, authorization, query, pagination, data, dependency or UI changed.
Each down migration drops only the indexes created in its up migration.

| Index                                                                                                       | Path and shape                                                                                                                                                                                    |
| ----------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `journal_entries_entity_date_order_idx` (`organization_id, legal_entity_id, transaction_date, id`)          | Finance journal and recent entries: entity scope and transaction date/ID ordering. Both sort fields have the same direction in the matched paths.                                                 |
| `invoices_entity_due_order_idx` (`organization_id, legal_entity_id, due_on, id`)                            | `BillingBook` entity invoice list: due date descending, then ID descending.                                                                                                                       |
| `leave_requests_employee_start_order_idx` (`organization_id, employee_id, starts`)                          | `PeopleDashboardData` leave requests for a single employee within an organization, newest start first. The manager-wide organization-only query is not an ordering match.                         |
| `media_items_folder_live_title_order_idx` (`organization_id, library_id, folder_id, trashed_at, title, id`) | `BrowseFolders`: exact organization/library/folder, non-trashed media, title then ID ascending, at most 100 items. It does not promise the same sort for recursive or text search.                |
| `media_items_library_live_updated_order_idx` (`library_id, trashed_at, updated_at, id`)                     | `DocumentLibrary`: allowed library IDs and non-trashed media, newest update then ID, at most 500 items. Best match for one selected library; cross-library global ordering may still need a sort. |

The existing join, global search, date-cast, multi-library and arbitrary
sort/filter variants may use other plans. A matching index does not guarantee
its choice or a performance gain. Ordinary index creation may lock writes on
large production tables; schedule an appropriate deployment window after
checking target PostgreSQL size and lock tolerance.

## Evidence

- Red: isolated SQLite `:memory:`, new indexed-columns Pest test failed with
  expected journal index missing (actual null; 1 test / 1 failed assertion).
- Green: explicit `DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL=""`,
  `vendor/bin/pest tests/Feature/Workspace/DefaultFinancePeopleMediaListIndexesTest.php tests/Feature/Workspace/DefaultListIndexesTest.php --do-not-cache-result`:
  **2 passed, 12 assertions**. The assertion compares names and exact column
  order from `Schema::getIndexes`.
- PHP lint clean on the three migrations and the regression; scoped Pint
  `--test` passed.
- The implementing agent used only isolated SQLite. The root then performed the PostgreSQL rehearsal documented below.

## PostgreSQL rehearsal

Ran in the existing disposable benchmark database, schema `qa_mail` (not owner data), with 12,000 generated synthetic rows per journal, invoice, leave-request and media table, valid seed reference IDs, and default PostgreSQL planner settings. The initial synthetic media fixture was rejected by the existing readiness check because it did not create versions; the entire transaction rolled back. Repeated with draft/trashed-only synthetic media and committed the synthetic fixture. Analyzed all four tables.

All five named indexes were present after migrate, absent after rolling back only these three migrations, present again after reapply; `Missing foreign-key indexes: 0` both times. Representative `EXPLAIN (ANALYZE, BUFFERS, COSTS OFF)` selected each new index:

- Journals: explicit default sort became a backward index scan, although the reversal status subquery still scans posted rows.
- Invoices: full sort became backward index scan.
- Leave: bitmap scan uses the new index; sort remains for this unbounded per-employee result.
- Media folder and single library: bitmap scans now include the non-trashed predicates; top-N sort remains at tested cardinality.

The unchanged queries and varied selectivity mean the exact benefit in production will differ; these are access-path checks, not a promised latency improvement. No claim about global derived-list ordering or actual media storage health in the intentionally synthetic benchmark.

Integrated local gate: `{"tool":"pest","result":"passed","tests":287,"passed":286,"assertions":3763,"duration_ms":37877,"skipped":1}`; TypeScript exit 0; lint/format clean; PHPStan zero errors; Pint passed; module isolation `0 refs`; CSS token audit `TOTAL {} dry run`.
