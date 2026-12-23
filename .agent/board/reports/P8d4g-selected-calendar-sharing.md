# P8d4g — Selected personal calendar occurrence sharing

## What I did

Added owner-only JSON status for at most 25 current eligible occurrences and an explicitly confirmed share for one selected occurrence/version/grant generation. No task title, notes, link, attendee, token or provider identifier is exposed. Sharing requires a confirmed secondary calendar with valid binding and destination. Pending duplicate receipts do not cause duplicate provider dispatch. A changed occurrence requires fresh consent; uncertainty and expired leases block further dispatch. Unexpected event-worker errors are reported without provider exception content, preserving the durable lease.

## Checks

- SQLite: initial sharing tests 3/84; combined final sharing and Finance scenario tests 23 passed, 156 assertions, one PostgreSQL-only test skipped.
- PostgreSQL 17: all 41 calendar feature regressions passed, 581 assertions before additional hardening; final combined targeted sharing and Finance scenario tests 24 passed, 172 assertions.
- Red/green synthetic provider failure proved failed-job redaction, expired lease review, malformed destination rejection, and no automatic replay.
- Scoped PHPStan and Pint; independent authorization/privacy/version review. All provider requests were faked, none live.

## Screenshots

Backend only. Explicit selected-occurrence UI and browser proof follow separately.

## Self-review against guide

No organization-wide automatic sync, no title, no real external request, no schema changes. Rechecks exact membership, source, revision, generation, provider binding, destination and uncertainty before enqueue and worker dispatch. Queue only contains an outbox ID.

## Data and speed

Bounded owner-only status; test compares one and 25 items with under 15 queries and no per-item query increase beyond one. Duplicate local queue receipts are safe, while a single lease guards dispatch.

## Questions and gaps

Default-disabled. User-facing explicit setup and sharing, fake-provider browser workflow, staging worker supervision and real separately authorized provider validation remain required. This is not production sync approval.
