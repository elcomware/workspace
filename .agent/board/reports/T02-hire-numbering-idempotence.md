# T02 · Idempotent employee numbering

## What I did

Allocate the employee reference only inside the locked first-hire action, after the existing employee check. The desk no longer advances counters before calling it. A legacy caller's supplied number is ignored on new creation, while existing and historical employee numbers remain unchanged.

## Checks

- Red direct first hire incorrectly stored a forged typed reference. Independent isolated PostgreSQL and SQLite suites: 18 tests/107 assertions each. Integrated PostgreSQL 18/107, SQLite focused 3/53; foreign-key index audit zero. Scoped PHPStan and Pint passed.
- Actual two-client PostgreSQL lock waits: same offer returns one employee and the same EMP-0002 without an extra counter, one contract and onboarding plan. Distinct concurrent hires receive EMP-0003/0004. Rollback preserves counter 4; retry uses EMP-0005. Historical EMP-0001 unchanged.
- Independent review approved exact SHA-256 `d9b060e6027eee39c1ec0a46fdcecea286fc8f88d91eaf567a4e1a95ef5020cc` and reran SQLite 1/13.
- Exact source `e4a12b02f6a4c335242bb0a1ac82da41b08e1a35`: [hosted CI 51326043275](https://github.com/elcomware/workspace/actions/runs/51326043275), all steps successful.

## Screenshots

None: number allocation behavior and transaction integrity; no visual changes.

## Self-review against the guide

Preserve existing people.manage authorization, tenant offer scope and accepted state. No payroll/financial posting changes or historic renumbering. Internal action idempotency does not change existing HTTP application-state eligibility for a second submission after hired.

## Data

No migrations or production writes. Synthetic tests only.

## Speed

Number sequence acquired once for a valid first hire, no extra consumption on retry; no production latency claim.

## Questions and gaps

Other planned document types and unsupported legal-entity scope, denied posting paths and the separate proposal-reference integrity issue remain distinct. See the T02 adoption audit; do not manufacture absent workflows or revise existing reference history.
