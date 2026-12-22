## What I did

Added one private Calendars screen from Organisation settings. Company reporting years have explicit dated rules, a first-period preview, current and next periods, and change history. A month change takes effect at the next reporting boundary and can produce a clearly shown shorter first period. No company calendar is assumed until a manager configures it.

Legal entities show accounting-year dates based on their current settings. Existing entity records link to the calendar instead of silently changing a month in place. New entities retain their accounting start-month choice at creation.

## Checks

- Test first: the new route gave 404 and the old accounting month edit succeeded before the fix.
- Isolated PostgreSQL: 16 tests, 192 assertions (new calendar tests and existing legal entities).
- Isolated in-memory SQLite: 16 tests, 192 assertions.
- Scoped PHPStan: 0 errors. Pint, frontend formatting and diff check passed.
- Exact client/SSR build and real Chromium workflow passed: opened settings, configured July, scheduled April at the next July boundary, kept both entity ranges unchanged, followed the entity deep link and returned, then checked the French phone layout. The first browser pass exposed an inaccessible native month label; explicit labels fixed it. No page errors.

## Screenshots

- `calendars-en-1440.png`: English desktop, separate periods and effective change history.
- `calendars-fr-390.png`: French phone, scheduled period and accounting entities without horizontal page overflow.

## Self-review against the guide

One route for calendar settings, no duplicate navigation or guessed January company reporting year. Only organisation-wide Access management can view and set rules; active entities are tenant-scoped. Company years do not change Finance, accounting, payroll runs, leave, contracts or existing report coverage.

## Data

One additive table, with a tenant-scoped actor foreign key, explicit start months, unique effective date per organisation and recorded audit events. Future rules are serialized under the organisation lock; prior configuration stays untouched. The tests use synthetic records and verify the accounting guard leaves a closed period intact. No production data changed.

## Speed

Uses a bounded history query and indexes involved in definition and lookup. No browser polling or new dependencies.

## Questions and gaps

A separate effective accounting calendar and transition workflow must precede safe entity fiscal-year changes, including propagation to Finance and reference numbering. This slice does not retroactively infer fiscal years, reclassify existing Strategy scorecards or change old report defaults.
