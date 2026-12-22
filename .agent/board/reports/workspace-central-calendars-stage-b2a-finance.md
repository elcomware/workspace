## What I did

Finance now uses the selected legal entity’s accounting year for report dates, period creation and reviewed draft tax. Trial balance uses the year containing the selected “As at” date, not the year containing today. Ledger, income and posted cash reports retain explicit ranges. If a date predates the entity’s confirmed history, Finance asks for a start date instead of inventing a year; reports and exports use the resulting explicit range. Pre-calendar entities keep their existing month-based default.

Period creation uses the resolved year’s actual end and keeps existing rows untouched, including closed historical periods. A missing historical period is not generated once the entity has a confirmed baseline. Reviewed tax uses the server’s date bounds, keeps frozen saved history and revocations, and remains an internal draft workflow.

## Checks

- Test first: a 2026 trial balance incorrectly used 2027’s start date; a six-month stub generated twelve months. Both regressions now pass.
- Scoped Finance regressions cover prior and current entity windows, explicit recovery, historical retained closed periods, next-year creation, frozen tax estimates, the same existing scoped currency safeguards and CSV filters.
- Fresh PostgreSQL: 22 passed, 599 assertions. SQLite: 19 passed, 480 assertions, three deliberate PostgreSQL-only skips.
- Exact production client and SSR build passed. Actual Chromium confirmed July trial/cash defaults, the exact CSV dates, no totals/export for unknown history, and an explicit date chosen in the French phone UI restoring the trial and matching CSV. No overflow or page errors. Final build also verified the current posting badge is absent in reports and remains visible on Journals.
- Review correction: impossible, empty, text and array trial dates now return the existing invalid-range state with no report or CSV; omitted and real leap-day dates work. PostgreSQL and SQLite each passed 5 focused tests / 388 assertions. Real French mobile income/cash date forms recover an explicit period and matching CSV.
- Scoped PHPStan: 0 errors; scoped Pint, frontend formatting and diff check passed.

## Screenshots

- `finance-confirmed-trial-en-1440.png`: selected report date uses July accounting start.
- `finance-historical-trial-fr-390.png`: no guessed year or export, with an accessible date choice.
- `finance-historical-trial-recovered-fr-390.png`: corrected explicit range and CSV available.
- `finance-income-historical-recovered-fr-390.png` and `finance-cash-flow-historical-recovered-fr-390.png`: French mobile explicit periods and matching exports.

## Self-review against the guide

Finance does not use the company reporting calendar for accounting. Finance periods are grouped from the server’s calendar, not inferred by the browser. Existing amounts, posted records, reference sequences and approved tax selections are not rewritten.

## Data

No schema change or production data. The stub and later dated years exercised by tests were created only in an isolated database as fixtures. The app still does not enable an accounting transition.

## Speed

Period creation reuses the calendar window already resolved under the entity lock. Before the fix, overview and journals each executed 31 queries. The original committed SQLite budget test now passes unchanged; both engines measured overview 29, banking 23, journals 29, ledger 22, trial balance 23, chart 25, assets 21 and periods 24. SQLite queried the full finance-page test suite plus calendar tests (15/626), and the equivalent committed PostgreSQL probe and date guards passed 6/503. Period grouping reads the entity’s timeline once. Tax editing fetches only the selected date’s small calendar object.

## Questions and gaps

Payroll and fiscal reference numbering still need their separate canonical migration. The Settings transition preview remains read-only.
