# L3c2 — Native learner and staff calendar

## Delivered

- Private client calendar with compact month, week, day and agenda views, independent IANA timezone and category filters. Same account sees its authorized project due dates, native session dates and started assessment deadlines. Reuses the shared civil calendar period and time-layout components; does not invent milestones, tasks or provider synchronization.
- Selected-day inspector, session detail, scoped private meeting information, explicit cancellation status and UTC iCalendar download without meeting URL. Session detail and export recheck current learner access, including payments; date title entries alone do not grant access. Staff calendar has a separate bounded, organization-scoped learning source; assigned facilitators can see only their own offering schedules.
- Reference 19: compact cream heading, connected view tabs, category colour badges, month grid and selected-day inspector, no inappropriate staff tabs in the client shell. Outside-month empty sixth week omitted only if no real entries; full accessible labels retain untruncated event names. Calendar active state is distinct from My learning.

## Verification

- Full local suite on implementation: 1,022 passed, 22,940 assertions, 126 skipped; additional focused local calendar/learning session assertions: 7 tests, 237 assertions. Final focused PostgreSQL 32 tests, 974 assertions; no missing foreign-key indexes. Added IANA date conversion crossing midnight, invalid view, canceled export denial, unrelated learner and facilitator isolation; new registered source adds one bounded query, 25 vs 500 rows remains constant at seven.
- PHPStan, Pint, TypeScript, client and SSR build, configured formatting/lint, module isolation (0 references), design token check and 6,873 matching translation keys. Actual browser synthetic account with real project granted via delivery/portal actions and native cohort sessions: four calendar views, authorized session detail, private ICS, 12 EN/FR light/dark desktop/tablet/mobile screens with no page errors or horizontal overflow. Actual additional session on the selected project due day via the native authoring action; no fabricated real customer or course claim.
- Visual comparison to approved 19 preserved compact calendar and right inspector, real seeded entries and account permissions. No external calendar sync or production deploy; project dates are actual deadlines, not fake appointments.

## Remaining

Unified overview and mixed account with actual purchase, course covers, other approved raster screens, report workspace, video/audio playback, instant digital training checkout, confirmation, operations and 21-screen final manifest. Google Calendar provider activation remains separate.
