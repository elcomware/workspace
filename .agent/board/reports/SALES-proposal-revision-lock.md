# Sales · Proposal revision saves

## What I did

Proposal saves now lock the organisation row before allocating a new reference or reading the highest revision. Revisions are unique per organisation and reference, not per opportunity. Locking the parent also works when there is no previous revision to lock. The revision aggregate is read without a locking clause. The existing proposal, lines, permissions and audit behaviour remain unchanged.

## Checks

- New regression on PostgreSQL 17, before the fix: SQLSTATE `0A000`, `FOR UPDATE is not allowed with aggregate functions`.
- Complete Sales feature folder after the fix: PostgreSQL 17 and SQLite each passed all 6 tests (129 assertions).
- Actual PostgreSQL concurrency: while the first transaction held the parent row, the second, independently connected request was observed waiting on `FOR NO KEY UPDATE`. Once released, the two requests for the same reference on different opportunities committed revisions 1 and 2.
- Actual authenticated Chromium: edited the proposal, saved a draft, and reopened revision 3 under the same reference. A direct database assertion confirmed both previous drafts were superseded and revision 3 remained draft. Browser and database rehearsal exited 0.
- Both changed PHP files passed Pint and PHP syntax checks. `git diff --check` passed. See the exact pull request for hosted CI.

## Screenshots

Actual local browser evidence at 1440 px: `sales-proposal-revision-r3-1440.png`. The run log is `sales-proposal-concurrency-and-ui.log`.

## Self-review against the guide

No new screen or controls. The existing draft editor, proposal register, reference, lines and audit path are preserved. Existing uniqueness constraints remain the fallback.

## Data

No migrations or writes to the owner database. Concurrency and browser checks used an isolated PostgreSQL database and synthetic proposals only; the temporary database, document root and synthetic storage were removed.

## Speed

The proposal revision write path is serialized within each organisation. On PostgreSQL the parent lock uses `FOR NO KEY UPDATE`, which remains compatible with ordinary foreign-key references. No index or cache added. No production-load benchmark is claimed.

## Questions and gaps

A read-only scan also identified aggregate locking in Delivery's deliverable-version publishing action. It is separate from this Sales change and no Delivery files are included here.
