# L3e1 — Course and programme catalogue (reference 04)

## Delivered

Replaced the previously text-only catalogue with a native visual workbench: compact organisation metrics, upcoming real session and cover, connected catalogue tabs, independent display-language selector and delivery/content-language/publication/search filters, six-card grid and matching list view, compact shared pagination, and exact root/child navigation. Cards use approved private pinned media rather than generic placeholders when an actual reviewed cover exists. Actual counts, delivery modes and published locales are shown; reviewed lesson counts are not presented as learner progress. The latest snapshot determines publication, not merely a reviewed draft.

## Verification

Full local Pest: 1,025 passed, 126 skipped, 23,365 assertions. PostgreSQL: 39 passed, 1,926 assertions, no missing FK indexes. Focused catalogue and seed checks: 3/165, with exact course and programme rows, filtered self-paced data, published covers and invariant bounded query count (all versus programme rows). PHPStan, Pint, TypeScript, formatting/lint and client/SSR builds passed. Actual seeded PostgreSQL browser loaded six pinned covers, moved through Courses, list/grid, search, correct nested course, and 12 EN/FR light/dark desktop and phone views without overflow/page errors; final locale badge layout rechecked.

## Boundaries

The seeded parent programme and child course share the same original course artwork by design, and counts are the actual synthetic enrolments. The mock has more unrelated courses; it is not evidence of existing commercial training. A private visual comparison is retained. No public publication, real learner data or deployment.
