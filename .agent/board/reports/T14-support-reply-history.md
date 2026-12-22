# T14 · Bounded staff Support histories

## What I did

Selected native staff inbox tickets now load the latest 25 replies and use a cursor for older 25-reply windows, ordered by actual creation time and ID. A tenant-scoped private GET returns one preceding page; the original message remains visible. Polling updates the latest inbox without replacing historical windows or moving their scroll position. Sending a reply returns to latest. Retained latest public direction/time independently of private notes.

## Checks

The initial regression observed 500 replies instead of 25; corrected SQLite 2 tests / 121 assertions and PostgreSQL 3 tests / 154 assertions. The tests traverse all 500 tied/backdated replies exactly once, reject wrong-ticket and overflowing cursors, verify ordinary member and nonmember boundaries, no read mutation and stable payload. Scoped PHPStan zero and Pint passed. Independent source review found no access or data blocker.

## Screenshots

Actual Chromium on disposable PostgreSQL with 65 synthetic messages: English desktop showed 25 replies, inspected older twice, 16-second poll retained the older window, latest restored, a synthetic actual reply succeeded; French 390px had no overflow or JavaScript errors. No real client data or remote requests.

## Self-review against the guide

Uses existing compact buttons, short labels and native SupportThread. Server validation and tenant membership are independent of the UI. The client portal, notes/files and mutations retain their original paths. No schema change except one additive ordering index.

## Data

No mutation when paging. No raw provider data or stored client history changed. Scope matches the existing member-only staff Support page; internal notes never enter the portal through this endpoint.

## Speed

The selected-thread 25/500 fixture now holds 25/25 queries and 12088/12056 response bytes on PostgreSQL. The separate inbox 25/500 fixture remains bounded at 23/23 queries and 9031/8990 bytes. Composite ordering index supports chronological cursor ordering. No additional outbound I/O.

## Questions and gaps

This scope applies to the native staff inbox only; the saved legacy table route and client portal histories remain separate bounded-work opportunities. Hosted checks required before merge.
