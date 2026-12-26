# A3b · Sales resource-scoped reads

## What I did

Separated contacts, accounts, pipeline and proposals into concrete read capabilities and independent export controls. Sales navigation shows only entitled destinations. The shared Sales controller resolves each view's required permission before loading data. The contact directory omits pipeline rows, filters and actions where pipeline access is absent; account detail and enquiry detail require the appropriate additional resource. Proposal readers receive their own proposal data without unrelated lead activity, answers or private briefs. The dashboard summary and priority sources use the same resource grants. The role matrix includes the new operations.

- `Modules/Sales/app/Http/Controllers/{SalesController,ContactWorkbenchController}.php`
- `Modules/Sales/app/Services/{SalesDashboardData,ContactDirectory,ContactWorkbenchData}.php` and scoped PipelineSummary contract.
- `Modules/Sales/resources/js/Components/` and shared staff navigation/role desk.
- `Modules/Access/app/Services/ResourcePermissionCatalog.php`, bootstrap, migration and translations.
- Added resource-specific authorization tests; updated the former unconditional contact read test to require explicit permission.

## Checks

| Check                             | Command                                                                                        | Real final output                                                                                   |
| --------------------------------- | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| Repository Pest                   | `vendor/bin/pest --parallel --processes=4 --compact`                                           | 1,213 total, 1,073 passed, 25,419 assertions, 140 skipped, result passed                            |
| TypeScript                        | `npm run types:check`                                                                          | exit 0                                                                                              |
| PHPStan                           | `vendor/bin/phpstan analyse --no-progress`                                                     | result passed, errors 0                                                                             |
| Pint                              | `vendor/bin/pint --test`                                                                       | result passed                                                                                       |
| VP                                | `npx vp check`                                                                                 | 1,594 files correctly formatted; 626 files with no lint errors/warnings                             |
| Module boundaries                 | `php scripts/agent/xmod.php`                                                                   | 0 refs                                                                                              |
| Tokens                            | `python3 scripts/agent/tokenize.py`                                                            | TOTAL {} dry run                                                                                    |
| Media doctor                      | isolated scratch storage, `php artisan media:doctor`                                           | Media storage is healthy. Shared test storage had four unrelated orphan fixture files; not deleted. |
| Fresh PostgreSQL                  | checked elcomware_freshcheck name, `php artisan migrate:fresh --seed --force --no-interaction` | exit 0, Learning module seeded; existing Reporting module has no seeder warning                     |
| Upgrade                           | `php artisan migrate --force --no-interaction` on disposable visual review SQLite              | 2026_12_29_000062_register_sales_read_operations DONE                                               |
| PG resource tests and index audit | SalesResourceReadsTest, SalesWorkflowTest, DashboardTest                                       | 13 passed, 325 assertions; Missing foreign-key indexes: 0                                           |
| Catalogue and navigation          | translation check; resource/nav Node tests                                                     | 7,546 identical EN/FR keys; 12 passed, 0 failed                                                     |
| Assets                            | `npm run build:ssr`                                                                            | exit 0                                                                                              |

## Screenshots

Actual Chromium screenshots in isolated visual review: owner EN desktop, independent contacts-only reader EN desktop and French dark 390px. Reviewed reader layout; removed irrelevant columns and actions from read-only layout, verified final render. Both reader modes exclude create, import, export, pipeline and proposal routes; direct restricted requests return 403. Screenshot paths are retained in the local review evidence, not published into the repository. Other Sales write screens are unchanged and will be re-reviewed in the subsequent operation migration.

## Self-review against the guide

Only meaningful controls are shown for this capability. Existing shared table, split pane, translations and role matrix are reused. No new color tokens or custom layout system. The feature remains a read migration, not the entire authorization rollout.

## Data

Added migration 2026_12_29_000062_register_sales_read_operations; concrete resource codes mapped to prior synthetic baseline roles for continuity. No owner database modified and no real account, mail, payment or deployment operations. Final removal of superseded broad grants follows complete migration of remaining callers.

## Speed

Request-scoped canonical capabilities avoid repeated access queries. Contacts-only directory avoids lead-side union; account counts and proposal data are selected only with entitled capabilities. No new indexes, queued work or caching introduced. PostgreSQL index audit remains zero.

## Questions and gaps

Remaining Sales creation, lifecycle actions and cross-module authority require their own exact grants; do not treat this phase as completion of the canonical-only rollout. All old permission records and old runtime aliases must be removed after their remaining consumers are migrated. No user decision needed.
