## What I did

Rehearsed the reported missing Strategy relation on an isolated, populated PostgreSQL database. The source migration was already present in main; no runtime query workaround or schema change is needed when the migration is pending.

- Historical source: `e0a7b39ce3605d92b33014ba1d90ff390cdea213` (the first-parent revision before PR #194 added the source tables).
- Target application source: `acf6a8f8faafd9cceb1120747068a7c031a5e885`.
- Added `scripts/agent/rehearse-strategy-upgrade.php`, an explicitly enabled testing-only fixture with exact database and loopback guards. It requires an empty historical fixture, and verifies the restored copy's snapshot before writing new test readings.

## Checks

The local runtime was PHP 8.4.29, PostgreSQL 17.12 and Composer 2.11.4 on x86_64. The old code migrated normally into the new disposable `elcomware_freshcheck` database; I created a fictional organisation, manager, reviewer, plan, indicators, an exact manual reading, a zero, an independently validated ratio contribution and a key result. The snapshot includes IDs, relationships and readings from ten populated Strategy tables. The PostgreSQL server listened only on 127.0.0.1:55432.

- Historical snapshot: `fbec3f481a559a1e351db8fec7bc5350fcddd6073dfb1da149da03f8b52f0430`.
- Restored a custom PostgreSQL dump into a different disposable database (`workspace_r0_upgrade`), then ran normal `php artisan migrate --no-interaction` using the target source. **24** migrations completed, including `2026_12_25_000026_create_indicator_source_periods`.
- Second migration run: `INFO Nothing to migrate.`; migration status contained no Pending rows. Both source tables resolved through the runtime connection.
- Restored snapshot: `fbec3f481a559a1e351db8fec7bc5350fcddd6073dfb1da149da03f8b52f0430` (identical).
- Final independent restored-copy rerun: `PASS: manager KPI dashboard, exact reading, zero vs unknown, validated ratio, ordinary manual write and mixed-method rejection.`
- PostgreSQL index audit: `Missing foreign-key indexes: 0`.
- Local client and SSR production build: `✓ built in 2.97s` (SSR final line). Initial feature-test run failed because the Vite manifest was not yet built; after the actual build the same focused tests passed: 12 tests, 192 assertions.
- Scope-only PHPStan: `{"tool":"phpstan","result":"passed","errors":0}`; Pint: `{"tool":"pint","result":"passed"}`; PHP syntax clean; module isolation: `0 refs`.
- Whole-repository checks: exact hosted CI pending for this PR.

To reproduce, use the pinned old and target source checkouts, their locked dependencies, and a disposable local PostgreSQL server on port 55432. Explicitly set `APP_ENV=testing`, `WORKSPACE_R0_SYNTHETIC=1`, the PostgreSQL connection, and non-external queue/mail/cache settings. On the old source, run normal migrations into an empty `elcomware_freshcheck`, then run the fixture script from the new checkout with the old checkout as working directory and argument `prepare`. Save its printed hash. Restore a dump into an empty `workspace_r0_upgrade` and run normal migrations from the target checkout. Run the script from the target checkout with argument `verify` and the saved hash. It expects a pristine restored copy and refuses a different database. Do not point this fixture at an existing development or production database.

## Screenshots

No UI or rendered layouts changed. The local dashboard data service was exercised on populated PostgreSQL, and related HTTP feature tests passed after compiling actual frontend assets. No new screenshot claim.

## Self-review against the guide

The runtime, views, locale files, routes, workflows and lockfiles are unchanged. The test script is deliberately isolated from ordinary application startup.

## Data

No new migrations or seeders. No operations on the owner's `elcomware` or any production data. A second new disposable PostgreSQL cluster restored the same historical dump and repeated the final upgrade fixture successfully. All temporary PostgreSQL instances stopped.

## Speed

No runtime query or index changes. The index audit was clean on the upgraded fixture.

## Questions and gaps

The owner must still run the existing migration on the confirmed local development database if pending, after a backup. If it is already marked run but unresolved, compare the runtime/migrator database and schema; do not edit the migration ledger or create substitute tables manually.

Code rollback is separate from schema upgrade. On a third disposable copy of the upgraded fixture, pinned historical source `3c097047c8a4cc35e1a8ac05b581a9119c37368a` read the validated ratio as 90.000000, but accepted an ordinary same-year scalar on that ratio indicator that the current writer rejects. This older source is not compatible for Strategy writes after the new policy is used. Do not authorize a Laravel downgrade simply because the additive schema boots; the initial public rollback remains the static site. No earlier live Laravel release was deployed or tested. Native ARM/PG18 and the real host remain separate gates.
