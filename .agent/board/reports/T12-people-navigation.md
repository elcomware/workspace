# T12 · People navigation in three clicks

## What I did

Moved the People directory, organisation, hiring, open roles, onboarding and leave into the main People group alongside the existing Team, Payroll, Performance and Careers destinations. Every peer route has one main link. Removed the duplicate People tab strip, preserving record-level profile, reporting line, performance and onboarding actions. Directory now has concise English/French labels, including summary counts, columns, actions and help; employee-entered names and positions are not translated.

The sidebar chooses the explicitly selected authorised organisation, or the first authorised organisation on Dashboard. The middleware now provides a narrow navigation-only `canManagePeople` flag for exactly that organisation using the existing AccessControl contract. It uses the same `people.manage` or `access.manage` test as the existing People workspace. It does not change route-scoped `workspace.permissions`, backend policy checks, record data or user roles. Hiring is omitted for regular staff, and the old direct Hiring URL still falls back to the directory for staff as before.

## Checks

A regression test first failed because `workspace.navigation.canManagePeople` did not exist. After implementation it verified an owner on the default Alpha organisation, the same person as a volunteer in Bravo, a staff-only default organisation and a user with no membership. Whole repository:

| Check            | Result                                        |
| ---------------- | --------------------------------------------- |
| Pest parallel    | 264 passed, 3,163 assertions, 1 skipped       |
| TypeScript       | Exit 0                                        |
| PHPStan          | 0 errors                                      |
| Pint             | Passed                                        |
| npm check        | 526 formatted, 367 linted, no warnings/errors |
| Module isolation | 0 refs                                        |
| Token audit      | TOTAL {} dry run                              |
| Client and SSR   | Production builds completed                   |

## Screenshots and browser

Real app on isolated seeded PostgreSQL, using the actual sign-in, language switch and workspace menu. All ten owner People destinations took two clicks from Dashboard at 1440 English and three taps at 390 French. Nine regular-staff destinations took three taps at 390, with no hiring link. A direct regular-staff Hiring URL rendered the directory. Verified one active canonical main link, no duplicate People tab strip, no horizontal overflow on the tested routes, and opened a directory record and returned with browser back. The same signed-in owner switched to a synthetic volunteer organisation using the account selector and then back; Hiring disappeared and reappeared with the authorised organisation. This verifies route discoverability and scope, not every business transaction.

## Self-review

Used existing main shell, shared table and navigation contracts; kept the existing People components and employee record actions. Added no new permissions, endpoints, database schema or legal rules. French directory text is included in the translation key audit; other People page bodies retain their existing translation coverage and will need separate work.

## Data

Disposable seeded PostgreSQL and synthetic role fixtures only. No owner database, real HR record, application, leave request or payroll processed.

## Speed

For explicitly selected organisations, reuse the already resolved permission list. The fallback organisation uses one active membership lookup and one effective permission lookup, not a per-link or per-organisation scan. T14 performance measurements and index/caching/queue work remain separate.

## Questions and gaps

Completed a real French route crawl: 38 sidebar destinations at 1440 and 390 (76 checks), all HTTP 200, no horizontal overflow or JavaScript errors. Duplicate link candidates remain in Ecosystem and Settings (both widths); Finance was the pre-PR #5 version in this base. Inspect those candidates and address remaining peer navigation in bounded branches. No production deployment or all-workspace readiness claim.
