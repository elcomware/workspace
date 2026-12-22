# T14 · Foreign-key index audit

## What I did

Measured a newly migrated, disposable PostgreSQL 17 schema. There were 57 referencing foreign keys without a valid, ready, nonpartial B-tree index whose leading key columns cover that foreign key. Added a read-only `php artisan db:index-audit` command for the current PostgreSQL schema, which exits nonzero on missing indexes or a different DB engine; added the check to the repository guide. Added 56 explicitly named, additive indexes in 13 migration files. The four-column media uploads index also supports its three-column leading FK. Existing migrations, constraints, workflow/lock files, and real data are unchanged.

| Migration scope | New indexes |
| --------------- | ----------: |
| Access          |           1 |
| Delivery        |          22 |
| Finance         |           1 |
| Media           |          14 |
| Payroll         |           2 |
| People          |           2 |
| Performance     |           1 |
| Portal          |           1 |
| Publishing      |           3 |
| Root numbering  |           1 |
| Sales           |           1 |
| Strategy        |           3 |
| Support         |           4 |
| Total           |          56 |

## Checks

Test-first: command absent in the SQLite feature test, then test passed (a different engine explicitly fails instead of silently passing). Scratch PostgreSQL incremental baseline 57, migrated to 0, and deliberately checked the detector with a synthetic composite FK: wrong leading index, INCLUDE and partial indexes left count at 1; a full B-tree with the first two keys in reversed order brought it to 0. Removed the two synthetic tables. Rolled back the 13 new index migrations on the scratch schema: 57; reapplied: 0. Fresh separate PostgreSQL installation with all migrations/seeders: 0; Media Doctor healthy, repeat migration nothing to migrate.

| Check                    | Result                                          |
| ------------------------ | ----------------------------------------------- |
| Pest parallel            | 269 passed; 3,412 assertions; 1 skipped         |
| TypeScript               | Exit 0                                          |
| npm check                | 532 formatted, 367 linted; zero warnings/errors |
| PHPStan                  | 0 errors                                        |
| Pint                     | Passed                                          |
| Module isolation         | 0 refs                                          |
| Token audit              | TOTAL {} dry run                                |
| PostgreSQL fresh install | All migrations/seeders completed                |
| Media Doctor             | Media storage is healthy.                       |
| Repeat migration         | INFO Nothing to migrate.                        |
| Audit                    | Missing foreign-key indexes: 0; exit 0          |

The local checks ran on the current combined verification checkout; this PR contains the audit/index/documentation/test files only. Exact CI checks the branch separately.

## Screenshots

No UI changes in this slice. Exact console proof captured from the disposable baseline, incremental migration, edge fixture, rollback/reapply and separate fresh installation.

## Self-review

No business logic or access changes. The command reads PostgreSQL system catalogs only, in the selected active schema. Only valid live ready B-tree leading columns count; partial indexes and included (non-key) columns are excluded. Names are explicit and shorter than PostgreSQL's identifier limit. Every migration has a reverse operation. Standard index creation can lock writes on large installed databases, so schedule any existing production rollout appropriately. Do not run migrations against the owner's database from this scratch computer.

## Data

Both scratch databases expressly verified as `elcomware_freshcheck`, separate schemas `qa_index` and `qa_indexfresh`. No owner DB, no actual contacts/accounts, no destructive real-data changes. Only synthetic audit test tables created/dropped in scratch.

## Speed

57 foreign-key lookup gaps removed; the indexes support equality lookups on referencing FK columns and make corresponding parent updates/deletes efficient. No latency percentage inferred from index creation alone. Began measuring the next slice: fourteen synthetic authenticated requests against seeded PostgreSQL (post-index baseline, fresh PHP process per request); all returned HTTP 200. Counts: Dashboard 64, Strategy 94, Business units 94, Finance overview 29, Journals 37, Trial balance 23, People 42, Onboarding 42, Payroll 36, Sales 50, Delivery 49, Operations 27, Settings 44, Publishing 64. These are query counts, not a production benchmark. Prioritise Strategy/Dashboard/Publishing and the repeated query shapes before claiming the roughly 30-query target. Actual list-specific default sort/filter indexes, lazy-loading, queued work and caching still require follow-up.

## Questions and gaps

This is T14's FK index audit slice, not the entire speed or production-readiness task. Default list-specific indexes, page query counts and budgets, prevention of lazy loading, queues/exports/imports, cache invalidation and hosting/Octane decisions remain open.
