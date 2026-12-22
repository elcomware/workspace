# P1 · Protected roster preview

## Scope

Read-only JSON preview of individual, team, unit with optional descendants, and organisation review subjects. No review is created or reassigned by requesting a preview.

## Implementation

- Resolve subject scope from dated People and Access contracts. Include no-account employees in unit and organisation scopes; a team assignment requires its dated membership record. Traverse descendants with a visited set so malformed cyclic data does not hang the request.
- Propose recorded manager, otherwise team lead or unit head where applicable, only when a current staff member has an active account and differs from the subject. Unavailable or self-conflicting suggestions remain unresolved; never select a peer automatically. Historical or future dates have no inferred manager or lead. Dates use the application's local calendar.
- Use stable identifiers and a separate current reviewer list, with scope selection options. No assignment authority is conferred.
- The GET route requires active membership, verified authentication and existing Performance manage authorization, validates dates and typed scope IDs, denies other tenant and unknown scope IDs, and sends private no-store cache headers.

## Verification

- Red: preview service absent; route returned 404 to an authorised founder before implementation.
- SQLite and separate PostgreSQL 17: 3 preview tests/42 assertions (6/72 together with both roster contracts). Individual, team, unit, descendant, missing reviewer, self conflict, suspended manager, historical subject, invalid date, missing scope ID, foreign unit, ordinary user, suspended membership and outsider tested.
- Real service-level database query count at 25 and 500 contracted staff is exactly five on both SQLite and PostgreSQL. It excludes HTTP authorization and response serialization; no claim of endpoint latency.
- PHPStan zero errors and scoped Pint passed. Exact CI and independent review required before merge.

## Remaining

Interactive preview with scope, dates, roster and explicit conflict resolution; secure override/launch audit and immutable snapshots. Existing annual review flow remains unchanged. This is not complete P1.
