## What I did

Added one private GET for selecting an entity, assessment date, and optionally one exact contract before reviewing Payroll estimates. The backend provides the selected assessment's financial year using the shared legal-entity calendar; there is no primary-entity or calendar-year fallback.

- An organization Payroll manager sees only names, IDs, currency and frequency of contracts with explicit non-synthetic employer records for the selected entity. A current exact activation is a candidate; cancelled, expired or displaced assignments with saved estimates remain accessible as history.
- Employer selection first ranks all entities' assertions for the exact contract, so a later transfer cannot revive an old entity's activation. Parameter choices rank the latest effective version for each entity and code before eligibility and cannot fall back when that version is unusable.
- The selected contract's employer-version identifiers, effective dates and safe record labels are separately restricted to organization Access managers. No raw evidence, pay values, source digest, contract fingerprint or commitments are returned.
- The lists are separately cursor-bounded at 20 items. Selected-contract context stays available when changing pages. The underlying write still performs the authoritative validation under its normal locks.

## Checks

| Check                               | Actual output                                                                    |
| ----------------------------------- | -------------------------------------------------------------------------------- |
| Test first                          | Absent endpoint returned 404 instead of rejecting an unauthorized user with 403. |
| Dedicated PostgreSQL 17             | 13 passed, 621 assertions; index audit missing foreign-key indexes: 0.           |
| In-memory SQLite                    | 10 passed, 397 assertions; 3 intentional PostgreSQL precision skips.             |
| Scoped Pint, PHPStan and whitespace | Passed; 0 static analysis errors.                                                |

The HTTP fixture covers wrong entity/contract, direct unauthorized access, synthetic exclusion, Access-only employer identifiers, non-January boundaries, current approved candidates and historical selection after revocation. It checks for no salary or private source in responses and requires private no-store.

## Screenshots

Not applicable: backend discovery only.

## Self-review against the guide

Contracts are scoped before looking up People selector rows; no tenant-wide employee listing, default entity assumption or source disclosure. Existing developer setup and real Payroll writes are not changed by this route.

## Data

Read-only. No migrations, actual employee data, external calls or background work.

## Speed

Each list has an independent keyset cursor. Candidates use existing contract/effective-date indexes and only recheck protected approval for a bounded page. No broad hosted check was run in this lane.

## Questions and gaps

Candidate status helps the operator navigate; only the authenticated estimate command guarantees the protected configuration is still usable at write time. The UI and browser walkthrough are separate.
