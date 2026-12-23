# T15 · Expanded workspace translation regression

## What I did

Expand the existing paired-key scan through merged FinanceFrame, settings sessions, CMS page builder, integrations, B4W comparison, Strategy KPI detail, Delivery templates/charter/wizard and shared DateField. Existing authored data and translation keys preserved.

## Checks

- Hosted source PR #267 c969466077e79757b0fec87c4179b18bd32530bb, [run 51307964003](https://github.com/elcomware/workspace/actions/runs/51307964003): success. Pest 24 skipped, 747 passed (17276 assertions); PHPStan [OK] No errors; Pint PASS 1710 files; VP 946 formatted, 464 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy; SSR/TypeScript/fresh PG passed.
- Final integrated local parallel 749 passed, 24 expected skips, 17,282 assertions. Actual representative EN/FR browser route, wizard, KPI, CMS, integration, session and public flows verified in their scope reports.

## Screenshots

No new UI changes. Prior per-slice captures and actual browser workflows; not exhaustive every control/state at all widths.

## Self-review against the guide

Paired keys covered without translating authored records or legal data. No generated placeholder or dependency change.

## Data

No migration or production data.

## Speed

Test-only; no runtime overhead.

## Questions and gaps

Final report-only CI; broader translation/width/role verification remains in integrated acceptance.
