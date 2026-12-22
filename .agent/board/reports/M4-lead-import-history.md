# M4 · Limit historical data transferred by batch lead import

## Goal

The authoritative final import previously loaded every historical enquiry model for the tenant even for one submitted contact. It checked both stored email and phone, irrespective of channel or status. Preserve that decision and batch rollback semantics; the duplicate advisory is not an authoritative substitute.

## Change

Use a tenant-scoped SQL candidate shortlist for PostgreSQL and SQLite, then perform the exact original PHP ASCII lowercase/trim and phone normalization on the raw columns. SQL is only a superset filter; exact verification still decides duplicates. Stream potential candidates with a bounded page, retaining only requested matching keys, and stop after all requested contacts are matched. Unusual request encoding or a different database driver reverts to exact streaming rather than returning incomplete results. SQLite's embedded NUL behavior is handled conservatively.

## Measured verification

- Test-first baseline: 25 Enquiry models hydrated for a single historical duplicate; expected at most one, red.
- Final seeded tests measure rows actually returned by the captured SELECT and Enquiry hydration, with a duplicate in the last historical row.

| Historical records | SQLite rows returned / models hydrated | PostgreSQL rows returned / models hydrated |
| -----------------: | -------------------------------------: | -----------------------------------------: |
|                 25 |                                  1 / 0 |                                      1 / 0 |
|                500 |                                  1 / 0 |                                      1 / 0 |
|              10000 |                                  1 / 0 |                                      1 / 0 |

- SQLite: three tests, 31 assertions. PostgreSQL 17 separate disposable database: three tests, 32 assertions including explicit expected driver assertion.
- Parity tests include uppercase ASCII email, phone formatting and exactly one 00 prefix, numeric and empty normalized keys, terminal LF, invalid phone false-positive rejection, Unicode non-folding, SQLite embedded-NUL case, raw alternate channel and tenant separation. Duplicate within batch rolls back preceding save; another tenant with the same contact does not block import.
- PHPStan final run zero errors. Initial test-only closure tracking caused static false-positive diagnostic; replaced with the normal query-log capture and replay on the synthetic duplicate test. Pint passed. Exact full CI required.

## Remaining

The returned-row and hydration budgets pass for the measured fixture, but the SQL expressions may still scan the tenant's rows; this is not an index-use, query-count, concurrent import atomicity or universal latency claim. A future indexed normalized-expression design must cover all direct and bulk write paths and both database grammars. Existing concurrent import/capture/edit check-then-write race requires its own tenant-scoped locking design without preventing legitimate repeated enquiries. No financial posting or external provider behavior changed.
