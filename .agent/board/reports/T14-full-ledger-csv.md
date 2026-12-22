# T14: General Ledger CSV includes the whole selected range

## Problem and change

The existing General Ledger download requested page 1 with 500 rows from a
service that clamps pages to 500. The download looked successful and omitted
every later movement. The on-screen ledger still uses the same pagination.
The download remains an immediate, authorized response with the same URL,
filename, UTF-8 CSV, column order, decimals and memo-over-description rule.

`BooksController::exportLedger` still validates account and dates, resolves
the current organization and legal entity, and rejects an account outside
that selection before creating the response. It now passes a lazy iterable
to the existing CSV writer. `LedgerReports::ledgerExportRows` uses the same
posted-movement query, deterministic order (transaction date, journal entry
ID, journal line ID), running sum and four-decimal formatter as the ledger
screen. The opening before the first requested day is aggregated once in the
same SQL statement, so it and the exported movements use the same statement
snapshot. The last selected date remains included. No repeated page/window
query, new permission, storage, queue, dependency, or migration was added.
Trial Balance still uses the same writer with its existing rows.

## Local evidence

- Red: the real HTTP test seeded 502 in-range posted movements; the old CSV
  contained 501 lines including the header, instead of the expected 503.
- The regression checks a 502-movement response, a prior opening, same-day
  order, credit and running balance beyond the old cutoff, inclusion of the
  last day, exclusion of the next day, CSV quoting for a memo with a comma,
  one ordered window statement, and rejection of a foreign-entity account
  and a user with no membership. The existing viewer rule permits active
  members and was not tightened or broadened.
- Exact Finance module feature suite on SQLite `:memory:`: 35 passed,
  294 assertions. PHP lint, scoped Pint and scoped PHPStan (0 errors) passed.
- The implementing agent used only SQLite; root independently ran the exact HTTP regression on disposable PostgreSQL below.

## Remaining checks

Actual disposable PostgreSQL HTTP regression: `{"tool":"pest","result":"passed","tests":1,"passed":1,"assertions":15,"duration_ms":9901}`. Explicit isolated database/schema `elcomware_freshcheck|qa_ledger_csv|92` confirmed migrations on PostgreSQL; `Missing foreign-key indexes: 0`. Inspect large-range throughput, query plan, PHP/PDO and proxy buffering/timeouts in staging. Rows are not collected in an application array, but this is not an
assertion of constant memory downstream or in the database driver. Large
authenticated exports may still need a separately designed queued workflow;
that must not replace immediate normal downloads without a verified result
retrieval and permission model.
