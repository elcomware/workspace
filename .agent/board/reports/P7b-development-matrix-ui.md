# P7b — Manager development matrix

## What I did

Added a manager-only, explicit confirmed-cohort picker and count-only development matrix in questionnaire management. The latest released individual results are partitioned by immutable scoring policy; awaiting publication and unclassified results remain separate. No guessed historic team membership, individual identities, raw answers, reason or automatic HR recommendation. Missing or partial axis thresholds display as not set rather than inventing a placement.

## Checks

- Red: real built app returned 404 on missing manager matrix route.
- SQLite and PostgreSQL 17: 6 tests, 284 assertions each (pure counter and real launched/published synthetic cohorts). Manager and tenant guards, exact selection and pagination, 500/501 cap, no private data and private/no-store headers.
- Actual Chromium authenticated synthetic manager: English 1440 light and French 390 dark. Selected the cohort, saw exactly one occupied cell, separate unreleased count, no private employee or answers, no horizontal overflow, 500 or browser errors. Screenshots visually inspected.
- TypeScript, Vite production build and scoped Pint passed; source static analysis checked before submission.
- Hosted CI pending.

## Screenshots

Actual desktop English and phone French dark matrices, with compact summary cards at left and matrix aligned beside them. No production data.

## Self-review against guide

Uses shared panels/help tips, separate policy choice, responsive layout and exact frozen cohort. No automatic employment, promotion or pay decision inferred.

## Data and speed

No schema or per-result lookup. Bounded 25/26 launch list, 500 target maximum and indexed latest release read; source tests preserve constant query count.

## Questions and gaps

Broader individual development agreements, workflow optimization and final staging acceptance remain separate. The matrix is descriptive, not a recommendation.
