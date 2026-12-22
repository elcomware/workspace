# T14 · Reject lazy loading outside production

## What I did

Enabled Laravel's Eloquent lazy-loading guard when the app is not in production, exactly as T14 specifies. Added a regression verifying the flag, that a real uncached membership-to-user relation on a multi-row result throws the framework's lazy-loading violation, and that eager loading the relation succeeds. The production setting remains unchanged.

## Checks

Red: the guard flag was false before the change. Green: one focused test with four assertions passes. Full local Pest: 279 passed, 3,627 assertions, one skipped. TypeScript passed; 539 formatted files and 367 linted without warnings; PHPStan zero errors; Pint passed; module isolation zero references; token audit `TOTAL {}`. No frontend changes.

## Screenshots and browser

Fresh disposable PostgreSQL, synthetic owner, actual browser: crawled all 49 main sidebar destinations at 1440 and 390, for 98 route/viewport checks. All returned HTTP 200, zero page errors, zero horizontal viewport overflow. Captured and inspected the desktop and mobile contact sheets. No actual lazy-loading violation occurred in this crawl; no screen exceptions were suppressed or ignored. The full screenshot and crawl archive is saved privately as `Workspace-Lazy-Loading-Crawl-20261222.zip`.

These are route render checks, not acceptance of every workflow or visual detail. Existing English-only labels and some dense forms remain UX work.

## Self-review

Uses the framework guard at application startup; no handler catches or suppresses violations. The regression exercises the actual exception and the proper eager-loading alternative. No migration, no new permissions, no changed frontend or production configuration.

## Data

Fresh synthetic PostgreSQL and SQLite test databases. No owner database, public deployment or existing records affected.

## Speed

The guard is a development diagnostic, not a latency improvement claim. All 98 screen render requests succeeded with it enabled. Per-list budgets still need additional measured tests.

## Questions and gaps

Next: tenant-scoped cache keys and after-commit invalidation, list-specific indexes, queue conversion and actual workflow testing, wider production readiness. The guard does not imply every possible action or role has been walked.
