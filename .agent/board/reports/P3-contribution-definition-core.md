# P3 · Strategic contribution definitions

## What I did

Strategy now owns typed, tenant-bound contribution assignments and immutable measured definitions. Company goals can cascade through business units, teams and individual employees, including those without a user account. This foundation is deliberately separate from strategic measurements and performance appraisals.

- `Modules/Strategy/database/migrations/2026_12_25_000024_create_strategic_contributions.php`: two additive tables with scope, source, parent version, period, exact decimal baseline/target, state, approval and audit identities; composite tenant foreign keys and indexes.
- `Modules/Strategy/app/Services/ContributionScope.php` and `ContributionDefinitions.php`: current active actor, dated staff/structure, parent scope/period, immutable source snapshots, distinct independent approval, explicit return reason, stale revision rejection, validated parent dependency and current/effective hierarchy checks at submission and approval.
- `Modules/Strategy/app/Models/StrategicContribution.php` and `ContributionDefinition.php`: application-level immutable identity and contents, limited status transitions; no legacy measurements modified.
- `tests/Feature/Workspace/Strategy/StrategicContributionTest.php`: synthetic company → Operations → Cleaning → Cleaner plus employee without an account. Parent approval, independent unit/team heads, invalid dates and source, stale revision, departed team membership, inactive reviewer, foreign tenant, exact PostgreSQL decimal precision.
- English and French validation strings, no new permission code.

## Checks

| Check                  | Command                                                                          | Real final output                                 |
| ---------------------- | -------------------------------------------------------------------------------- | ------------------------------------------------- |
| Focused SQLite         | `vendor/bin/pest tests/Feature/Workspace/Strategy/StrategicContributionTest.php` | 1 passed, 32 assertions                           |
| Focused PostgreSQL 17  | Same test in isolated `elcomware_freshcheck`                                     | 1 passed, 33 assertions                           |
| PHPStan                | `vendor/bin/phpstan analyse --no-progress --memory-limit=1G`                     | `{"tool":"phpstan","result":"passed","errors":0}` |
| Pint                   | `vendor/bin/pint --test <changed PHP files>`                                     | `{"tool":"pint","result":"passed"}`               |
| Full repository checks | GitHub Actions exact commit                                                      | Pending hosted run; do not merge unless green     |

## Screenshots

None; this is a backend foundation. The protected contribution workspace and end-to-end screens are a subsequent P3 slice.

## Self-review against the guide

Typed stable IDs, shared Access/People contracts, no direct cross-module imports; source snapshots are versioned rather than rewriting indicators. No real staff records. Supporting goals do not increase a KPI or appraisal score.

## Data

Additive migration only; no seeder changes and no migration against the owner's development or production data. Isolated SQLite and PostgreSQL scratch fixtures only.

## Speed

Composite tenant/objective, scope, parent, reviewer and revision indexes support scoped lookups and foreign keys. Decisions acquire a root row lock. No new UI page, queue or cache.

## Questions and gaps

P3 requires validated check-in/evidence workflow and staff/manager UI. P4 needs one authoritative indicator stream and unique result identity; no aggregation here. P5–P7 and M0–M6 remain open. Historical reporting structure is limited to the existing dated directory contracts, not invented retrospectively.
