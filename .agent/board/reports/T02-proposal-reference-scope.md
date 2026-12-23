# T02 — Proposal reference scope

## Change

Scope HTTP proposal revision references to the authorized opportunity under the existing organization lock. A blank reference generates a new number; an unknown reference, a foreign-tenant reference, or a reference belonging to another opportunity is rejected with neutral 422. Supersession is opportunity-scoped. Trusted historical direct-action behavior remains unchanged. No pricing, invoice posting or accounting changes.

## Verification

- Author's focused PostgreSQL and SQLite runs: 23 tests, 437 assertions each. Actual PostgreSQL action-level locks observed, revisions 1–4, invalid scope creates no extra row. No claim of HTTP-level concurrent execution.
- Independent exact-patch review and SQLite HTTP check: 1 test, 40 assertions. Four source blobs independently matched.
- Initial hosted run 51327712916 failed PHPStan solely on Pest test helper calls. The correction uses imported Pest Laravel functions, preserves all assertions and leaves product source untouched. Full configured PHPStan zero errors, focused PostgreSQL and SQLite 2 tests / 45 assertions each, Pint passed.
- Corrected source head `f45c7f44c2fc175682fbce536742921d2c1788bf`: [hosted CI](https://github.com/elcomware/workspace/actions/runs/51330316429) completed successfully.

## Remaining

This verifies the scoped proposal path, not every creator or statutory accounting record. Exact report-head CI and final integrated release verification remain separate gates.
