# Payroll · Pay run reprepare and voucher submission

## What I did

Bulk reprepare and individual voucher submission now take the same scoped pay-run lock before locking any existing voucher. Bulk preparation reads and locks the relevant vouchers in ID order and recalculates only drafts or returned vouchers. It cannot replace submitted, approved or paid figures or their lines. For the first creation of a pay run, the organisation lock protects the empty run slot until one run and one approval request are created. Both paths recheck the current payroll permission before updating a voucher. Finance approval and payment recording continue to lock only the voucher.

## Checks

- Before the fix, two independently connected PostgreSQL processes overlapped on a draft being submitted. The waiting batch executed an update and changed the synthetic bonus from 777.0000 to 0.0000 while the voucher still appeared submitted.
- After the fix, PostgreSQL observed the waiting batch on the existing pay-run lock. The submitted status, original bonus, notes, exact same line IDs and single submission trail survived. A separate concurrent first-creation case observed the second worker waiting on the organisation lock and retained one run, one approval request and one submitted voucher.
- The complete People feature folder passed on PostgreSQL 17 and SQLite: 13 tests and 406 assertions on each. Tests also cover a revoked preparer, protected later workflow states, normal draft recalculation and rollback after a failed audit.
- PHP syntax and scoped Pint passed. `git diff --check` passed. The concurrent rehearsals are in `payroll-batch-race-red.log` and `payroll-batch-race-green.log`. See the exact review branch for hosted checks.

## Screenshots

No visual changes. These checks exercised action tests and actual overlapping database transactions, not a browser walkthrough.

## Self-review against the guide

No user interface, payroll calculation, rounding, contribution, statutory rule, payment action or Finance separation-of-duties rule changed. The existing run reference and approval are reused when two preparers open the same period and currency. SQLite uses date-only lookup for Eloquent's midnight text representation; PostgreSQL retains indexed date comparisons.

## Data

No migration, owner data, real payroll or payment. Tests used synthetic vouchers and a temporary PostgreSQL database. A failed audit write preserved the previous draft amounts and original lines.

## Speed

For existing runs, the parent lock is per organisation, period and currency, and the scoped voucher locks are obtained in one query. Only first run creation takes the organisation lock, and PostgreSQL ordinary foreign-key references remain compatible with that lock. No production throughput benchmark is claimed.

## Questions and gaps

This is a workflow integrity fix, not statutory payroll certification. No payment files, payroll submissions to authorities or transfers are generated.
