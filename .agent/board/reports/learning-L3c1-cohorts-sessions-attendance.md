# L3c1 — Cohorts, sessions, instructor and attendance

## Delivered

- Native future session authoring against exact offering, with independently translated titles, unambiguous civil date/time and IANA timezone, online HTTPS link or in-person location, optional exactly assigned instructor. Prevent overlap, stale edit and past mutation; explicit cancellation reason.
- Manager and offering-scoped facilitator workspace, paged attendance register, append-only attendance/correction revisions and independent authorization. Attendance never implies assessment success or completion. Meeting links appear only in an authorized selected record; not the list or audit.
- Reworked selected cohort against approved raster 07: compact header and actual summary metrics, four connected areas (Participants, Sessions, Registration, Attendance), shared paged DataTable and right next session, seat allocation, registration and access panels. Actual learner initials instead of fictional profile portraits; lesson progress, recorded attendance and capacity come from records, not mockup values. Session tabs preserve existing staff navigation.
- Registered the numbered 21-screen raster-to-app acceptance gate in .agent/tasks/learning-raster-parity.md; remaining screens must be reviewed against the actual approved images, not marked done from functionality alone.

## Verification

- Actual synthetic scratch browser: two-locale session creation, previous session marked then corrected (Excused); actual instructor assignment; expanded cohort with 20 registrations, 18 confirmed, 12 lessons and 12 scheduled sessions, actual progress and attendance from the native actions. Inspected screen 07 side by side with the running app; compacted rows, header and right controls, preserved actual participant initials and real denominators. Twelve cohort and twelve session views across EN/FR, light/dark and 1440/1180/390, no overflow or browser errors in the completed test runs. Browser restarted after a dynamic-import failure during a rebuild; repeat passed.
- Local 1,022 passed, 22,903 assertions, 126 skipped; PHPStan/Pint/TypeScript/client and SSR/formatter/lint/module isolation (0 references), design tokens and 6,865 translation keys green. PostgreSQL fresh 27 tests/778 assertions, no missing foreign-key indexes. Existing scratch schema upgraded through seat review and session/instructor migrations, index audit clean.
- No real course, payment, participant identity, external meeting join or deployment.

## Remaining

Client calendar month/week/day/agenda, staff calendar learning source, unified client dashboard/records, reports, media playback, instant digital checkout and operational backup/retention; final raster parity gate. Cohort imagery reflects permitted existing data rather than invented people.
