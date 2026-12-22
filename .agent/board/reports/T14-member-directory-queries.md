# T14 · Batch member names and role titles

## What I did

The existing member directory repeated profile, active-membership and user lookups on each call. Replaced them with one scoped query joining membership to user and left-joining profile on both organisation and member. Preserves active membership ordering, preferred nonempty profile names, user-name fallback, and organisation privacy. No persistent cache. Added batched earliest current role titles to the existing MembershipRoles contract with matching null/real implementations; Strategy's members list now resolves titles in one query rather than one per member. The original one-member method remains unchanged.

## Checks

Red directory regression measured 3 queries rather than 1; role batching did not yet exist. Green tests verify one query each, profile and blank-name fallback, excluded inactive and foreign members, expired/future roles ignored, and the first current role matches the original title method. Six assertions.

| Check            | Result                                          |
| ---------------- | ----------------------------------------------- |
| Pest parallel    | 273 passed; 3,428 assertions; 1 skipped         |
| TypeScript       | Exit 0                                          |
| npm check        | 534 formatted, 367 linted; zero warnings/errors |
| PHPStan          | 0 errors                                        |
| Pint             | Passed                                          |
| Module isolation | 0 refs                                          |
| Token audit      | TOTAL {} dry run                                |

No frontend/migration changes in this slice.

## Screenshots and browser

This is a query-only slice. Actual seeded PostgreSQL authenticated HTTP requests all returned HTTP 200; previous screen shapes remain unchanged. A separate Strategy browser check was completed in the preceding optimization slice.

## Self-review

Role selection orders by the existing assignment ID and exactly matches current start/end semantics. Explicit tenant-aware join conditions for profiles, memberships and roles. The earliest assignment remains a display label, never a new authorization grant. No cached permission or request state.

## Data

Synthetic disposable database only, no real member names or permissions edited.

## Speed

The same fourteen actual requests were measured with the same synthetic account, post-Strategy optimization before/after this change. SQL statement counts, not latency:

| Route            | Before | After |
| ---------------- | -----: | ----: |
| Dashboard        |     64 |    62 |
| Strategy         |     58 |    52 |
| Business units   |     58 |    52 |
| Finance overview |     29 |    29 |
| Journals         |     37 |    35 |
| Trial balance    |     23 |    23 |
| People           |     42 |    38 |
| Onboarding       |     42 |    38 |
| Payroll          |     36 |    34 |
| Sales            |     50 |    48 |
| Delivery         |     49 |    47 |
| Operations       |     27 |    25 |
| Settings         |     44 |    44 |
| Publishing       |     64 |    64 |

## Questions and gaps

The general target of roughly 30 queries is not met yet on most routes. Publishing eagerly prepares multiple inactive screens; Dashboard loads multiple read models and needs further targeted profiling. Still pending: list-specific indexes, lazy loading, queues, cache invalidation and the wider production plan.
