# L3d4 — Staff Learning Reports (reference 18)

## Delivered

A management-only reporting workspace with four compact metrics, period/course/cohort/locale filters, course completion bars, released assessment results, attendance trends, completion breakdown, expiry attention and paginated cohort performance. Export is limited to the currently displayed aggregate cohort page rather than raw learner records.

- Enrolments are grants created in the selected period. Completion is a recorded completion, not a guessed grade; progress can be a completed lesson or attempted assessment.
- Expiring access and pending marking are current independent attention counts. Attendance uses the latest revision per session and grant, excluding excused and unrecorded observations. Missing evidence is distinct from zero.
- Released attempts use the latest corrected grade. Pass rate excludes attempts with no pass threshold. Trend lines only connect adjacent weeks with evidence.
- Actual available facilitator count and course title/ID replace invented cohort names or portraits. The reference has three top courses; the assessment tab exposes the expanded eight-result view. The chart, expiry and table reflect actual records even if there is no evidence for a given period.

## Verification

Full local Pest: 1,022 passed, 126 skipped, 23,165 assertions. PostgreSQL: 36 passed, 1,726 assertions, no missing foreign-key indexes. Focused final SQLite and PostgreSQL checks: 3 tests and 538 assertions each. These verify corrected attendance (unknown, zero and 100%), corrected released grades, authorization, filters, bounded query count and CSV. PHPStan, Pint, TypeScript, formatting, module isolation, translation, token and client/SSR checks passed. Browser exercised actual synthetic data, both tabs, CSV and empty locale filter across 12 English/French, light/dark and desktop/1180/phone views. The reference comparison is retained privately with no actual customer data.

## Boundaries

No invented attendance trend, overall learner grade, public report, real payment or production deployment. The existing staff shell and chiseled shared tabs remain authoritative.
