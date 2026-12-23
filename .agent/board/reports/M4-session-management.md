# M4/T15 · Active session management

## What I did

Use the configured database connection and sessions table with active lifetime, signed-in user and current-session guards. Neutral responses for unknown, expired, foreign and already-revoked IDs. Unsupported stores show controls unavailable with an ordinary local sign-out option. Localized accessible controls and additive EN/FR vocabulary for forthcoming UI slices.

## Checks

- Exact standalone SQLite 5 passed, 104 assertions, exit 0.
- Integrated compatible PG 25 passed, 1,173 assertions; whole integrated SQLite 749 passed, 24 expected skips, 17,282 assertions.
- Whole integrated PHPStan 0; Pint, TypeScript, VP, module references, token checks passed.
- Hosted PR #252 source head 6ea040a93321d333e9960ab3e0045b6ce86e1faa, run https://github.com/elcomware/workspace/actions/runs/51301536777: success. Pest parallel: 24 skipped, 737 passed (16397 assertions), 54.49s, 4 processes. PHPStan [OK] No errors; Pint PASS 1707 files; VP 922 correctly formatted, 452 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. Fresh PostgreSQL install, SSR build and TypeScript all successful.

## Screenshots

Previous isolated PostgreSQL browser proof: separate nonremembered sessions, individual and bulk revocation, revoked browser next protected route redirected to login, current and foreign user unaffected; EN 1440 light and FR 390 dark plus help. Separate file-store run showed unsupported management and local sign-out. Complete screenshot matrix for release still pending.

## Self-review against the guide

Short labels and context help, neutral errors, no false successful state. A remembered credential can create a new session; deletion is not global remembered-login revocation. Already authorized in-flight requests may finish.

## Data

No migrations. No real session data touched. Test-only configured alternative table and isolated synthetic rows.

## Speed

One bounded owner/active query and explicit mutation on matching store; no new per-row query or unnecessary schema scan for non-database store.

## Questions and gaps

Report-only final hosted check; separately staged deployment requirement for database sessions; final M6 integrated host acceptance.
