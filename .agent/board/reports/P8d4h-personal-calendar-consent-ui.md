# P8d4h — Personal calendar consent and occurrence sharing

## What I did

Added compact Google Calendar connection and sharing controls to My Work's personal list and board and calendar, not assigned work. Routes must all exist. The personal projection supplies the exact owner-scoped occurrence ID, version and UTC timing; shared objects have no sharing ID. The confirmation shows the actual local interval or all-day date, including both dates when necessary. Every connect, setup, individual share and disconnect requires explicit confirmation. Status is read-only and manually refreshed; the UI never shares recurring siblings or private titles, notes or attendees.

Kept historical uncertainty visible; a valid previously confirmed destination can be refreshed by the event worker without an unnecessary reconnect. An unclaimed ready row cannot retain any claim, dispatch, finish or destination marker. Both request and worker call the same pristine-ready guard. A live creation claim is shown as creating, not resumable.

## Checks

- Red: expired confirmed access incorrectly requested reauthorization; sending looked resumable; corrupt ready direct POST returned 202. All corrected, stale queued provisioning worker sends nothing and preserves record.
- SQLite **51 tests / 822 assertions**, PostgreSQL 17 **51 / 822**, calendar suite plus owner/calendar and My Work page coverage. Read-only bounded timing query, only personal version exposed, role and privacy gates.
- Scoped PHPStan in configured paths zero, Pint, TypeScript and production Vite build pass.
- Actual authenticated PostgreSQL browser: two ordinary verified synthetic members, EN 1440 light and FR 390 dark. Fake OAuth navigation intercepted with no external egress; actual same-session callback, one explicit secondary calendar creation via fake provider and local queue worker. Cancelled confirmations made no mutation; selected timed occurrence alone reached fake provider with neutral title. Exact version/generation, stale revision 409 with no replay, edit not automatically shared, own list/board versus assigned, disconnect with no remote delete. Real default-disabled browser showed no connect or share controls. No browser errors or horizontal overflow. Inspected final screenshots, tightened spacing, status colors and dark dialog backdrop.

## Screenshots

Actual local browser using synthetic fixtures and a deliberately faked Google backend. No live Google account or provider activity.

## Self-review against guide

Independent review found a corrupt-ready direct/worker loophole; fixed and re-reviewed. UI scope and exact-version gates preserve owner-only access. No implicit sharing, no provider identities or credentials in response, no automatic resend, no claim that ambiguous attempts succeeded. Unsupported legacy timezones fall back to exact UTC for display.

## Data and speed

Existing bounded 25-item personal page query adds timing columns, not per-row queries. Calendar status is one scoped read on entry, selected occurrence one status request. No background browser polling, no provider calls to render. Queue contains only local IDs.

## Questions and gaps

Default remains off. Production needs separate provider consent/configuration, HTTPS callback, supervised dedicated worker and approved isolated live-provider canary. No claim of live cross-device synchronization, remote event deletion, automatic recurring sharing or full staging readiness.
