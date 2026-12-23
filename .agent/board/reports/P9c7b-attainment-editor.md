# P9c.7b · Versioned annual B4W attainment settings

## What I did

The company manager can revise the annual four ordered five-point thresholds in the current scorecard. The form begins with the existing policy (or blank for legacy), requests a reason, has contextual help and preserves local precision. A revision copies the immutable measurement rules and links, not current live target definitions, and never mutates an existing publication. No thresholds are guessed.

- `ReviseB4wAttainmentPolicy.php`: scoped manager authorization, positive locked witness and epoch, current-version compare-and-swap, bounded copy of annual anchors and metrics, private revision reason and structural audit only; rejects unchanged policy.
- `B4wAttainmentPolicyController.php`, scorecard GET, route: JSON-only, bounded input, rate limited; no private form flash; only current preview receives current version reference.
- `B4wAttainmentEditor.tsx`, scorecard page and locales: four exact decimal text fields, explicit Cancel resets unsaved values, localized input/output and feedback, shared controls.
- Publication test demonstrates live metric target changed, threshold revision retains frozen metric and original publication. Unauthorized, stale, invalid and unchanged requests rejected.

## Checks

| Check                                    | Command                                                             | Real output                    |
| ---------------------------------------- | ------------------------------------------------------------------- | ------------------------------ |
| SQLite                                   | `php vendor/bin/pest tests/Feature/B4wFivePointPublicationTest.php` | 1 passed, 34 assertions        |
| PostgreSQL 17                            | same against disposable database                                    | 1 passed, 34 assertions        |
| PHPStan                                  | `php vendor/bin/phpstan analyse --memory-limit=2G --no-progress`    | `"result":"passed","errors":0` |
| Pint                                     | `php vendor/bin/pint <touched files>`                               | passed                         |
| Frontend                                 | `npx vp check --fix <touched TSX>`                                  | no warnings or lint errors     |
| TypeScript                               | `npm run types:check`                                               | exit 0                         |
| SSR                                      | `npm run build:ssr`                                                 | exit 0                         |
| Full CI / fresh install / release checks | exact PR                                                            | pending                        |

## Screenshots

Actual Chromium on disposable data: English desktop opened form, edited threshold, cancelled and verified reset, revised with reason, observed updated level 4 while current score 3.97/5 stayed fixed. French dark 390 opened localized form with decimal comma; no horizontal overflow or console errors. Frozen prior publication remains level 1. Full visual matrix remains a release gate.

## Self-review against the guide

Shared fields/buttons and token layout; compact expandable form, short help, no invented thresholds. No duplicate Cancel action. No UI publication control in this slice.

## Data

Additive nullable reason column on immutable rules version, hidden from model serialization. Structural audit metadata never contains free-text reason; regression test checks the audit and serialization. No seeder change. Only synthetic disposable SQLite/PostgreSQL. New immutable rules revision; historical snapshots remain unchanged.

## Speed

Bounded copy with bulk inserts (maximum 30 anchors, 300 metrics); no per-metric query, no new index, queue or cache.

## Questions and gaps

Company-wide selection/initial measurement rules editor and exact review-token issue path remain separate. No production readiness claim.
