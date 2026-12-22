## What I did

Added explicit, one-to-one reconciliation of an existing bank transaction to an existing posted
journal line. The operator chooses and confirms the line. Nothing is posted, reversed or imported
by the matching operation.

- `Modules/Finance/database/migrations/2026_12_25_000108_create_bank_transaction_matches.php` and
  `Modules/Finance/app/Models/BankTransactionMatch.php`: tenant-scoped current association and
  composite foreign keys; one current match per transaction and per journal line.
- `Modules/Finance/app/Actions/SetBankTransactionMatch.php`: manager permission, source locks
  and exact one-sided signed amount/date/entity/currency checks; rechecks active finance permission
  after acquiring the data locks; atomically maintains the legacy pointer; conditional
  unmatch requires the currently expected match ID. Audits IDs only.
- `Modules/Finance/app/Services/BankMatchCandidates.php`, `BankingData.php`, match controller and
  the adjacent Finance bank routes: read-only eligible candidates, private JSON, later reversed
  matches flagged for review, legacy entry-only links shown and left untouched.
- `Modules/Finance/resources/js/Components/finance/BankingSection.tsx`,
  `BankTransactionMatch.tsx`, and `Modules/Finance/resources/css/bank-transaction-match.css`:
  optional inline confirmation from transaction actions; no candidate selected by default.

## Checks

| Check                         | Command or proof                                                                                      | Real final output                                                                                                                                                                          |
| ----------------------------- | ----------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Focused SQLite                | `php artisan test --compact Modules/Finance/tests/Feature/BankTransactionMatchTest.php`               | `{"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":87,"duration_ms":2833}`                                                                                                |
| Focused fresh PostgreSQL 17   | Same test file on dedicated loopback cluster                                                          | `{"tool":"pest","result":"passed","tests":5,"passed":4,"assertions":84,"duration_ms":5102,"skipped":1}`                                                                                    |
| PostgreSQL FK audit           | `php artisan db:index-audit`                                                                          | `Missing foreign-key indexes: 0`                                                                                                                                                           |
| PostgreSQL concurrency        | Two application processes, two bank rows, same journal line, first holds original entry lock          | `PASS competing worker got 409 after journal row was released`; `PASS exactly one match, one compatibility pointer and unchanged posted-entry count`                                       |
| PostgreSQL permission race    | Independently hold the journal lock and suspend the synthetic operator while each mutation is blocked | `PASS match refused with 403 after membership suspension committed`; `PASS unmatch refused with 403 after membership suspension committed`; match row and compatibility pointer unchanged. |
| Chromium workflow             | Rebuilt assets against loopback PostgreSQL; 1440/390 EN light and 390 FR dark                         | No default pick; exact candidate confirmed; matched; posted reversal flagged; explicit removal; no overflow or renderer error                                                              |
| Shared types                  | `tsc --noEmit --incremental false`                                                                    | No output, exit 0                                                                                                                                                                          |
| Scoped PHPStan / Pint         | Changed PHP files                                                                                     | `{"tool":"phpstan","result":"passed","errors":0}`; `{"tool":"pint","result":"passed"}`                                                                                                     |
| Scoped VP / CSS policy        | Changed TSX/CSS                                                                                       | `pass: Found no warnings or lint errors in 2 files`; `TOTAL {} dry run`                                                                                                                    |
| Other whole-repository checks | Hosted integration gate, owner database migration, media diagnostics                                  | Not run for this slice; never migrated owner DB                                                                                                                                            |

The one PostgreSQL skip is intentional: the malformed two-sided journal-line regression exercises
SQLite, while PostgreSQL rejects that malformed fixture via its existing one-side CHECK. Both
new regressions failed before the hardening changes.

## Screenshots

Disposable synthetic QA captures were individually inspected: `bank-match-1440-en.png`,
`bank-match-390-en.png`, `bank-match-390-fr-dark.png` and `bank-review-390-en.png` under
the isolated banking rehearsal. They show the selected line and the later-reversed warning. The
French dark flow also accepted and removed its match successfully.

## Self-review against the guide

Shared Button, Panel and DataTable remain in use; the bank review adds no duplicate nav or new
modal. Permission, scope, stale selection and reversal eligibility are checked server-side. Exact
4-decimal signed amounts are shown so the reviewer can distinguish nearby amounts. The candidate
line discriminator is its record ID, not an accounting reference or ordinal.

## Data

Additive migration only: no backfill, no seed changes, no existing rows rewritten by the migration.
SQLite memory and a uniquely named disposable PostgreSQL database were used. No owner database,
real transaction, or external mail was accessed. Rolling back the schema leaves compatibility
pointers as legacy links and loses typed associations, so production rollback needs the normal
review and recovery plan.

## Speed

Tenant-first unique keys support current transaction/line lookup and protect concurrent writes.
The actor composite index supports the membership FK. The bank list is capped at the existing
200 and adds joined/status data in the same SQL query; candidate list loads at most 21 rows for
20 shown and uses a keyset. No queues, caches or periodic jobs added.

## Questions and gaps

One-to-one, same day only. Partial/aggregate matches, fee/timing differences, FX and automatic
matching remain out of scope. Legacy links are ambiguous and are not detached or rematched
through this workflow. A later reversal does not rewrite or silently clear the link; an authorized
operator sees the review status and can explicitly remove it.
