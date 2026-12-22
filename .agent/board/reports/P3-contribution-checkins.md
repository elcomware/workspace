# P3 · Versioned strategic check-ins and evidence review

## What I did

Record goal measurements as independently reviewed evidence, not strategic indicator measurements or appraisal grades. Owners or permitted administrators submit scalar values or bounded percentage-ratio numerator/denominator evidence. Distinct current authorised supervisors or administrators approve/return with a reason and audit trail.

- `2026_12_25_000025_create_contribution_checkins.php`: additive measurement kind and append-only check-ins, exact decimal quantities and tenant-qualified FK identity. A correction retains the original definition and reporting period; a later definition cannot rewrite earlier observations.
- `ContributionCheckins`, `ContributionCheckin`, `ContributionScope`, `ContributionDefinitions`: root lock; strict validated input, previous revision, period overlap, source definition, current actor and start/end/observed/current scope checks; immutable evidence, independent approvals, returned correction history. Percentage ratios require a percent definition and 0–100 targets; denominator and numerator are stored separately.
- `StrategicContributionTest`: actual employee scalar, independent paper team summary, ratio evidence, old-period scalar correction after disjoint revision, invalid no-account team link, self/unrelated/foreign rejection, stale/overlap rejection, immutable previous validated observation, no authoritative indicator side effect.
- Bilingual validation strings.

## Checks

| Check      | Command                                                                          | Actual output                                     |
| ---------- | -------------------------------------------------------------------------------- | ------------------------------------------------- |
| SQLite     | `vendor/bin/pest tests/Feature/Workspace/Strategy/StrategicContributionTest.php` | 1 passed, 56 assertions                           |
| PostgreSQL | Same focused test in isolated `elcomware_freshcheck`                             | 1 passed, 57 assertions                           |
| PHPStan    | `vendor/bin/phpstan analyse --memory-limit=1G`                                   | `{"tool":"phpstan","result":"passed","errors":0}` |
| Hosted CI  | Exact draft head                                                                 | Pending; merge only green                         |

## Screenshots

Backend only. Scoped employee and manager workbench follows separately.

## Self-review against guide

No cross-module imports, no new permission, no fabricated user identities, no private asset exposure. No-login employee team assignment is unsupported by the existing membership-linked roster. A lead may record actual shared paper evidence under the team goal, with separate independent validator; this does not create individual credit.

## Data

One additive migration. No real or production data, no seed changes. Scope checked at date anchors, not continuously between every date.

## Speed

Tenant, contribution, definition, period and previous revision indexes. Root row lock prevents concurrent contradictory submissions; no extra per-checkin queries in a read page because no list UI yet. No aggregate side effect.

## Questions and gaps

Immutable reporting-period dates require a future audited withdrawal/replacement if entered incorrectly. File attachments and protected contribution UI remain separate. P4 defines authoritative aggregation, unique result identity, nonoverlap and coverage. P5–P7 and M0–M6 remain active.
