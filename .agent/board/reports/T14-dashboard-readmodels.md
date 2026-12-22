# T14 · Reuse Dashboard read models

## What I did

Dashboard and daily priorities previously resolved two independent delivery read-model instances, each loading the same board columns, projects and tasks. Pass the Dashboard's existing request-local instance to the priority feed. This neither adds a persistent cache nor changes priority ranking or eligibility.

Combine the sales enquiry and proposal totals with conditional counts, preserving all existing status filters and the won-opportunity distinct count. Reuse the Strategy indicator years already read while building the planning snapshot. The scorecard requests only the planning and stakeholder data it actually uses, while the normal planning workspace still reads offer positions and outcomes.

## Checks

Red tests observed two board-column queries rather than one, five pipeline statements rather than three, and two unnecessary offer queries for the scorecard. Green tests preserve the live sales workflow tallies, direct stakeholder target years and scorecard commitment counts. All tests use disposable data.

Full local Pest: 278 passed and one skipped; 3,623 assertions. TypeScript passed; 538 formatted files and 367 linted without warnings; PHPStan zero errors; Pint passed; module isolation zero references; token audit `TOTAL {}`. Initial PHPStan found redundant null-safe aggregation properties and one missing test return type; those were corrected and every local check rerun successfully. No frontend or build output changes in this slice.

## Screenshots and browser

Actual newly seeded PostgreSQL with Chromium: Dashboard Overview, My work and Notebook at 1440 and 390, owner task editor opened, private note saved and reloaded, the second volunteer account saw its assignments and not the other account's note. No viewport overflow, no owner JavaScript errors. Same frontend source as the previous PR; backend-only changes. Strategy and Business units authenticated HTTP requests both responded 200. Browser and query measurements preceded the checker-only null-safe/return-type cleanup, which does not change the aggregate values; the full test suite was rerun afterward.

## Self-review

The existing source contracts remain within their module boundaries. The priority feed uses the same delivery instance only during the current operation, never across requests. Aggregate counts use SQL conditional counts (zero for no matching rows) and match the previous null/status predicates. Indicator years are derived only for the same first indicator already selected per objective, so the register's filtering and year mapping remain. Normal planning calls retain full offer data by default.

## Data

Synthetic disposable databases only; no migrations or real data modifications.

## Speed

Authenticated synthetic PostgreSQL measurements: Dashboard 60 to 52 SQL statements; My work unchanged at 17; Notebook unchanged at 11. Strategy and Business units each 52 to 51. One prior and one new seeded request measured the same route and account; no production latency claim. The general approximate 30-query target remains unmet for Dashboard Overview and Strategy.

## Questions and gaps

Further read-model optimisation, lazy-loading guard, list-specific indexes, cache invalidation, queued operations and the wider production-readiness checks remain.
