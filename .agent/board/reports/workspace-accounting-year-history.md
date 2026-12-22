## What I did

Made retained accounting years discoverable for archived legal entities. From Calendars, a manager can open the recorded history of an active or archived entity and check an exact date. Only a recorded window containing that date is shown; gaps and dates beyond recorded history are explicit. This does not turn an archived entity back on or change any accounting settings.

## Checks

- Test first: the history route returned 404 before the read-only feature existed. Focused tests cover exact boundary, omitted date, invalid/empty date, pre-baseline/mid-history/after-last gaps, archived retention, cross-tenant and role denial, indexed pagination and non-cacheable history.
- Fresh PostgreSQL: 9 passed, 295 assertions. SQLite: 8 passed, 291 assertions, one intentional PostgreSQL-only skip. Both include the existing central calendar feature suites. Scoped PHPStan returned zero errors; Pint, configured frontend formatting, TypeScript and production client/SSR builds passed.
- Review regression: oversized numeric entity identifier reproduced HTTP 500 before the fix. Malformed, zero, negative and overflowing identifiers now return 404 before the scoped query. The focused SQLite and PostgreSQL tests each passed with 126 assertions.
- Chromium EN desktop and FR phone: archived Settings link, inclusive short-year end, honest French gap state, no horizontal overflow or JavaScript errors, and no non-GET calendar request. Three recorded year windows remain, zero journals.

## Screenshots

- archived-history-en-1440.png: the selected June 30 date finds the short confirmed year, and retained history remains visible.
- archived-history-gap-fr-390.png: an archived entity’s original date ranges remain readable, with a clear “no recorded year” for the selected gap.

The exact isolated base was e0d7ec0a94ab7cdec1d049e383ca6d215fe5d63f; browser assets were calendars-CRxZo136.js and accounting-history-Da-VD9Ev.js.

## Self-review against the guide

The individual history route authorizes organization-level Access independently of visibility in the UI, scopes both entity and year queries, and exposes dates/status only, not the confirming person. The old active calendar route still refuses archived entities. Current confirmation and read-only future previews are unchanged.

## Data

No schema, calendar transition, official accounting entry, reference allocation, invoice, payment, rate, or legal deadline changed. Only synthetic records were used for verification. Historical settings are not inferred or rewritten.

## Speed

Archived entities with recorded windows and individual history both use bounded pages. Exact lookup uses the tenant/entity date index and an inclusive range, without loading all history.

## Questions and gaps

Accounting transition writes remain disabled while the documented entity-scoping dependencies are unresolved. This read-only history lookup is not a fallback for posting or any part of that release gate.
