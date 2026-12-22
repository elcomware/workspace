# Operations · Demo data stays out of production

## What I did

The default seed, direct Workspace demo seed and writing module/demo seeds now stop before database access unless both the Laravel runtime and configured environment are `local` or `testing`. `--force` does not bypass this check. This protects an existing organisation with the same slug as the local demo as well as an empty database.

Numbering defaults and deliberate reference initialization remain separate. An explicitly requested jurisdiction reference initialization outside local/testing inserts only missing draft or setup-needed pack and account reference rows. It does not overwrite existing reference metadata or load the example tax rate or example filing obligation. It does not verify or activate a jurisdiction.

## Checks

- PostgreSQL 17 and SQLite each passed the targeted boundary, numbering and jurisdiction suites: 23 tests, 156 assertions. All 23 demo entry points were verified to reject before performing a query, including from a configuration/runtime mismatch.
- Real Artisan commands with `APP_ENV=production` and `--force` rejected the default seed, direct Workspace/Finance/Publishing demo seeds and selected direct module seeds. Before/after comparisons of the full PostgreSQL data dump and SQLite file matched for both blank and populated disposable databases. Blank databases still had zero users, organisations, projects, invoices and payslips. The populated fixtures retained just their one pre-existing QA user and organisation and zero projects, invoices and payslips.
- Explicit jurisdiction initialization on the disposable production-mode databases loaded 19 packs and no rates or filing obligations. The tests checked 121 account references and verified preservation of existing pack source, verification state and account name.
- Real full seed on a clean disposable PostgreSQL schema with `APP_ENV=local` exited 0: 4 synthetic users, 1 organisation, 2 projects, 5 invoices, 2 payslips, 19 packs, 1 explicitly local example tax rate and 1 example filing obligation. Existing missing-seeder warnings for Integrations and Reporting remain.
- Scoped PHPStan and Pint passed; module isolation printed `0 refs`, and `git diff --check` passed. See the exact PR for hosted checks.

## Screenshots

No browser/interface change. The actual command output is in `demo-seeding-boundary-cli.log`; the local migration/seed output is in `demo-seeding-development-pg.log`.

## Self-review against the guide

The demo boundary precedes credential, media, financial and organisation creation, including direct leaf calls. The deployment guide's no-demo-seed rule is unchanged. Ordinary tenant/project creation, migrations, numbering initialization and reviewer-managed jurisdiction configuration are not replaced with sample data.

## Data

No deployment, migration change or owner database access. All rehearsals used disposable PostgreSQL and SQLite databases, synthetic fixtures, a temporary app key and a non-delivering mail driver. The databases and isolated synthetic storage were removed.

## Speed

The demo boundary checks the application environment and configuration without a database query. Explicit jurisdiction initialization is an administrative reference operation, not a normal request path.

## Questions and gaps

This blocks new demo seeding; it does not clean data left by an earlier deployment or protect a production database deliberately misconfigured as a local/testing connection. Real rates, filing rules and operating data still require verified, authorised configuration before live use.
