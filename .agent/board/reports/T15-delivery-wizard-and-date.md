# T15 · Bilingual Delivery wizard and shared date labels

## What I did

Translate project wizard steps, charter/template form labels and date chooser accessibility. Preserve exact canonical values submitted to application, underlying date functions and existing routes.

## Checks

- Hosted source PR #262 4d4159efefcc04ea62e7d41861c4e52fa67127f6, [run 51304903257](https://github.com/elcomware/workspace/actions/runs/51304903257): success. Pest 24 skipped, 743 passed (16720 assertions); PHPStan [OK] No errors; Pint PASS 1709 files; VP 927 formatted, 453 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. SSR/TypeScript/fresh PostgreSQL passed.
- Integrated local SQLite 749 passed, 24 expected skips, 17,282 assertions. Actual EN 1440 and FR 390 wizard, selected canonical phase labels/values, Charter, French chooser name and cancellation with no unexpected project creation.

## Screenshots

Actual isolated desktop and phone screenshots/route workflow verified. Full mixed themes, 1180 width and all control states remain integration coverage.

## Self-review against the guide

Short French labels and contextual help; canonical phase and submitted values unaffected. No duplicated options or raw unlocalized date control labels.

## Data

No migrations, production data or real project creation.

## Speed

No new queries or background work.

## Questions and gaps

Report-only final CI, final translation coverage scan, and integrated staging acceptance.
