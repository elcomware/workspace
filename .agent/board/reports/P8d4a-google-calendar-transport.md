# P8d.4a · Bounded Google Calendar transport

## What I did

Added a private transport without a live caller or worker. It uses only the original app-created calendar grant and fixed Google endpoints. A secondary calendar create never retries; ambiguous outcomes need review and a future durable single-use provisioning claim. Event insert uses one stable ID and a private ownership marker; a 409 confirms only the exact matching event and projection. Update requires the originally confirmed ETag and owned event; a stale or remotely changed event is never overwritten automatically. No notes, attendees, links, invitations or raw task IDs are sent. All-day civil dates and timed UTC instants are pinned.

- `CalendarEventDraft`, `CalendarTransportState`, `CalendarTransportReceipt`: bounded typed request and response values.
- `PersonalGoogleCalendarTransport`: fixed host, no redirect/retry, scoped binding checks before/after requests, strict receipts, conflict and quarantine states.
- `PersonalGoogleCalendarOAuth`: client-bound refresh, no scope escalation, rotated token returned only (not yet stored), configuration rotation rejects reply.
- `PersonalGoogleCalendarTransportTest`: 11 fake/unit scenarios including leap date, DST UTC instants, exact 409 recovery, foreign ownership, stale ETag/412, malformed receipt, rotated config, and no second create after an uncertain receipt.

References: [Google Calendar calendars.insert](https://developers.google.com/workspace/calendar/api/v3/reference/calendars/insert), [events.insert](https://developers.google.com/workspace/calendar/api/v3/reference/events/insert), [events.patch](https://developers.google.com/workspace/calendar/api/v3/reference/events/patch), [extended properties](https://developers.google.com/workspace/calendar/api/guides/extended-properties), [resource versions](https://developers.google.com/workspace/calendar/api/guides/version-resources), [OAuth offline access](https://developers.google.com/identity/protocols/oauth2/web-server#offline).

## Checks

| Check                         | Command                                                                                          | Real final output                                           |
| ----------------------------- | ------------------------------------------------------------------------------------------------ | ----------------------------------------------------------- |
| Red                           | targeted transport tests before class                                                            | 9 missing class errors                                      |
| Fake/unit                     | `php vendor/bin/pest Modules/Integrations/tests/Feature/PersonalGoogleCalendarTransportTest.php` | `"result":"passed","tests":11,"passed":11,"assertions":66`  |
| SQLite integration regression | transport, connection and outbox feature tests                                                   | `"result":"passed","tests":18,"passed":18,"assertions":159` |
| PostgreSQL 17 regression      | same against disposable PG                                                                       | `"result":"passed","tests":18,"passed":18,"assertions":159` |
| Workspace integrations        | transport and integration feature directory                                                      | 30 passed, 332 assertions                                   |
| PHPStan                       | `php vendor/bin/phpstan analyse --memory-limit=2G --no-progress`                                 | `"result":"passed","errors":0`                              |
| Pint                          | `php vendor/bin/pint <touched files>`                                                            | passed                                                      |
| Module boundary               | `php scripts/agent/xmod.php`                                                                     | `0 refs`                                                    |
| UI / screenshot               | no UI change                                                                                     | not applicable                                              |
| Whole exact hosted CI         | PR                                                                                               | pending                                                     |

## Screenshots

None; transport is not wired to UI. Existing local calendar functionality remains unchanged.

## Self-review against the guide

No actual external requests; all test HTTP intercepted and stray requests prevented. Typed minimal projections only. Worker must fence consent/account/generation and persist a confirmed app-created calendar identifier before calling event operations. Do not use this transport to enumerate calendars or activate real sync.

## Data

No migration, seeder, provider credential or real calendar is used. Disposable test-only data, HTTP fakes.

## Speed

No job or request on UI path. Fixed 3-second connect and 7-second request timeout. No new query, index or cache.

## Questions and gaps

Durable calendar create claim, outbox worker lease, consent recheck before each provider call, refresh rotation persistence, mapping ownership/ETag, conflict UI and explicit user activation remain. No claim of live Google sync. Update uncertainty is not automatically retried. No provider delete or existing-calendar adoption.
