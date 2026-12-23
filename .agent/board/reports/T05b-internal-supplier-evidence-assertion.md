# T05 · Internal original supplier posting assertions and review

## What I did

Add two append-only records for an internal proposal and a distinct human review decision. The proposal records the original eligible posted credit and pinned confirmed fiscal boundaries, exact currency/amount, dated opaque document identifiers and **declared** tenant CRM account. Existence of a CRM account proves neither supplier identity nor linkage to the posting. Confirmation rechecks the original posting and fiscal witness; the reviewer cannot be the submitter. Rejection is independent of current source eligibility. No route, report, payable balance, supplier directory, settlement, ledger posting or consumer is enabled.

Independent review detected a PostgreSQL entry/entity lock-order deadlock with real reversal. Corrected to scope and lock the eligible posted original entry then line then entity, re-read the source, and finally lock the immutable proposal for confirmation. Explicitly require PostgreSQL READ COMMITTED; no caller-owned repeatable snapshot or SQLite mutation. No edits to existing reversal or posting actions.

## Checks

- Exact source `866398d1a74ae70d9b3adadd597d899855d7abc3`: [hosted CI 51312932024](https://github.com/elcomware/workspace/actions/runs/51312932024), all steps success, including whole Pest, PHPStan, Pint, module and token rules and fresh PostgreSQL.
- Isolated root SQLite 1 test/2 assertions (reject unsupported mutation). Confirmed matching PostgreSQL source and assertion checks 2 tests/36 assertions; missing FK indexes 0. Earlier independent isolated PG 3/44 and SQLite 3/11 included Stage 0 companion coverage; no errors in scoped PHPStan/Pint. FinancePagesTest explicitly requires SQLite and was executed there separately, not claimed as a PG pass.
- Actual fresh isolated UTF-8 PostgreSQL test with two separate processes per case; all five second processes observed `Lock:transactionid` before the first was released. The repeatable-read cases also asserted exact messages and counts:

| Race                           | Losing operation result                              | Proposals / decisions |
| ------------------------------ | ---------------------------------------------------- | --------------------- |
| Actual reversal vs propose     | DomainException: Evidence is unavailable.            | 0 / 0                 |
| Actual reversal vs confirm     | DomainException: Evidence is unavailable.            | 1 / 0                 |
| Duplicate propose              | DomainException: Evidence is already recorded.       | 1 / 0                 |
| Duplicate review               | DomainException: Evidence is already reviewed.       | 1 / 1                 |
| Grant revocation vs review     | AuthorizationException: This action is unauthorized. | 1 / 0                 |
| Caller repeatable-read propose | DomainException: Evidence is unavailable.            | 0 / 0                 |
| Caller repeatable-read confirm | DomainException: Evidence is unavailable.            | 1 / 0                 |

The harness also asserted successful winning action IDs, actual posted reversal linkage, confirmed outcome, permission revocation, no unexpected stderr, exact row counts, and clean stop. Final line: PASS: five concurrent cases, two repeatable-read cases, exact messages and row counts. Independent source and concurrency review approved this bounded internal slice.

## Screenshots

None: no user-facing screen or route is introduced.

## Self-review against the guide

No changes to real data, financial postings, balances, rates or statutory assumptions. Tenant composite keys, scoped permission checks, separate reviewer, exact amount and locked source. Application-model event guards do not prevent an operator's privileged raw SQL edits; administrative access remains a separate controls issue.

## Data

Additive, tenant-scoped proposal and decision tables. Foreign-key indexes validated in fresh PostgreSQL. Rollback refuses to discard any recorded proposal or decision. No seed changes and no owner database migration run.

## Speed

Fixed bounded source/actor/entity lookup and locking; no per-item report query, no queue or cache. No page or request is wired to consume the new records.

## Questions and gaps

No verified supplier identity, payable amount, settlement, source-document authentication or due balance. Append-only supersession/correction and rejection replacement must be designed before exposing the workflow, then independently review actual permissions and source evidence. This is not complete T05 or an accounting approval.
