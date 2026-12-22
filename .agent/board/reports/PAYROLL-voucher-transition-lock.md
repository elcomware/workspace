# Payroll · Voucher decision and payment recording

## What I did

Approval, return and recording an existing payment now lock and re-read the voucher within its organisation. Finance permission, the expected status, the current preparer and the employee's link are checked before advancing the voucher. The status, decision or payment details, trail and audit record commit together. A second request based on an older status is refused rather than rewriting a decision or payment reference.

## Checks

- Before the fix, all three new regressions failed on real PostgreSQL: a stale decision and a stale preparer were accepted, and audit failure left the voucher marked paid.
- After the fix, the complete People feature folder passed on PostgreSQL 17 and SQLite: 10 tests and 375 assertions on each.
- Two independent PostgreSQL processes were observed waiting on the same voucher for competing approve/return requests, then for competing payment recordings. Both losing requests read the committed state after acquiring the lock and returned the stale-voucher validation. The fixture retained one approval, one payment trail and audit entry, and the original payment reference.
- PHP syntax, scoped Pint, and `git diff --check` passed. The concurrency run is in `payroll-voucher-concurrency.log`; see the exact review branch for hosted checks.

## Screenshots

No visual changes. This slice was verified through action tests and concurrently connected PostgreSQL processes, not a browser walkthrough.

## Self-review against the guide

No user interface, copy, rates, rounding or payroll calculations changed. The existing independent review rule, role checks, tenant boundaries and audit event names are preserved. A failed audit write cannot leave a voucher marked paid.

## Data

No migration and no owner records, real payroll or actual payment. The rehearsal used a temporary PostgreSQL schema and synthetic vouchers and references. The temporary database was removed.

## Speed

The lock is limited to one voucher in the selected organisation and held only for its transition. No new index, cache, queue, gateway calls or payment processing. No production throughput benchmark is claimed.

## Questions and gaps

- The bulk `PreparePayRun::handle()` checks voucher status before writing without locking the checked row. Its possible race with draft submission is a separate follow-up rather than a change in this transition slice.
- This records a payment reference only. It neither initiates payment nor establishes statutory payroll compliance.
