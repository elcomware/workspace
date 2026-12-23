# P7a — Protected talent-matrix counts

## What I did

Added a manager-only internal projection for one exact confirmed questionnaire launch. It counts only individual targets and their latest explicitly released correction, not unpublished moderation or collective results. Unreleased, released-unclassified, and policy-unbound results remain distinct. Cells use the exact frozen scoring policy and published method/version; unlike policies never combine. Missing or malformed thresholds, version types or bands are not assigned to the lowest cell.

## Checks

- Pure red: missing counter class. Green: three unit examples including duplicate targets and invalid bands.
- SQLite and PostgreSQL 17: six tests, 63 assertions each, using real synthetic roster/launch/moderation/publication actions.
- Test cases cover a policy with zero, one or both axis threshold pairs; latest correction counts once; no individual name, answer or reason in aggregate; denied ordinary/foreign actors and foreign launch; malformed result method, boolean/string policy version and invalid placement.
- Actual 500 targets accepted, 501 rejected; query count unchanged from two to 500 targets. The SQL caps targets before per-target indexed latest publication lookup.
- Scoped PHPStan: zero errors. Scoped Pint passed. Independent reviewer approved the corrected query architecture and the additional decimal/version type checks were implemented.
- Hosted CI: pending.

## Screenshots

No user-facing matrix route or page yet. This is the protected read service, not an exposed reporting dashboard.

## Self-review against guide

No raw scores or employee, reviewer or submission IDs leave the projection. No inference about historic team membership; exact frozen launch only. No automatic HR decision or employment recommendation. Exact policies, including missing thresholds, remain separate.

## Data and speed

No new migration. One bounded result query; existing composite target and publication indexes support exact scope and latest-version lookup. No N+1. Actual 500-case query count verified.

## Questions and gaps

Managers still need an explicit cohort picker, bilingual threshold/coverage labels, accessible count-only matrix and route, responsive browser proof, and audited private development workflows. This slice does not claim those or whole task completion.
