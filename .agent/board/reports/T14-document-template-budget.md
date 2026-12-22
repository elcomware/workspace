# T14 · Read only current templates in Document Studio

## What I did

Select current template IDs in the database, by exact persisted name within the workspace, highest revision and ID first. Hydrate only those candidates. Keep the prior loose-name grouping and stable most-recently-updated presentation ordering, including the old revision/ID tie break. No writer, API, preview, access, UI, schema or locale change.

## Checks

Exact base `7d83f9f523945596b1c327d15c800c336a222a99`. Red with old query: expected five candidates; 305 hydrated. Green on SQLite and real PostgreSQL 17 UTF-8: Documents feature suite **7 passed, 293 assertions on each**. Scoped PHPStan zero, scoped Pint passed, production frontend build 3.50 seconds, and clean diff. Feature checks include distinct case, compatibility for numeric-equivalent names, foreign tenant and role boundaries, valid latest wording, sorting by the winner’s update date and stable tie order. The first disposable PostgreSQL attempt used SQL_ASCII, which rejected unrelated existing accented JSON fixtures; the fresh UTF-8 run passed without altering source or fixtures.

## Screenshots

Actual Chromium, English desktop 1440 and French phone 390. An ordinary team member used the existing Templates button, saw one current Field handbook and the more recently updated Service note first, opened the current handbook with its exact title/salutation, and saw no old or foreign text. No document write, off-origin request, JS error, or phone overflow. See `studio-template-en1440.png` and `studio-template-fr390.png`.

## Self-review against the guide

Shared app controls and previews unchanged. Legacy alias grouping for numeric names such as “010” and “10” remains intentionally unchanged even though exact persisted names differ. Any future identity semantics change belongs in a separate reviewed task.

## Data

No data migration, write paths or owner data. Synthetic fixture in SQLite and isolated PostgreSQL. All temporary databases used only for verification.

## Speed

Template reads stay **one query** on both engines. Both drivers hydrate **305 → 5** model rows for the same four displayed choices. Measured body JSON passed to those models: **903,543 → 243 bytes** on SQLite and **903,854 → 254 bytes** on PostgreSQL (JSON formatting differs by driver). Those numbers are raw body bytes observed by the ORM, not end-to-end latency, whole response size, or database scan cost. The database still ranks matching historical IDs.

## Questions and gaps

Many distinct names still produce proportional candidates; the change removes revision growth from hydration, not catalogue growth. No production latency or hosted CI claim.
