## What I did

Replaced Banking's class-5 “Money you hold” headline with a posted cash position, showing positive and negative balances separately as of today's existing Banking date. This is a ledger read, not bank availability, reconciliation or forecasting.

- PostedCashPosition uses one PostgreSQL statement for the organization's selected entity, current chart and explicit same-currency mappings, including inactive accounts with history. Eligible posted balances exclude transit and unmapped wallet-like accounts; duplicate, invalid or wrong-currency mappings, wrong posted ISO and unsupported storage withhold figures.
- BankingData adds the typed position under the existing Finance read permission. BankingSection retains import, compare, match and ledger links, and describes the separate existing list as treasury ledger accounts.
- PostedCashPositionTest verifies four-place precision, cutoff, transit exclusion, distinct negatives, mapping and ISO failures, and same-tenant/other-tenant access.

## Checks

| Check         | Command                                                                                                | Real final output line                 |
| ------------- | ------------------------------------------------------------------------------------------------------ | -------------------------------------- |
| PostgreSQL    | PostedCashPositionTest, PostedCashMovementsTest and BankStatementComparisonTest on isolated PostgreSQL | 10 passed, 1 skipped, 158 assertions   |
| SQLite        | PostedCashPositionTest in memory                                                                       | 1 passed, 1 skipped, 2 assertions      |
| PHP           | Scoped Pint and PHPStan                                                                                | Pint passed; PHPStan passed, errors: 0 |
| Client format | Scoped VP format; git diff --check                                                                     | Exit 0                                 |

## Screenshots

Gallery: workspace-resume-evidence/finance-posted-cash-position/index.html. Actual available and unavailable screens in EN desktop and FR dark phone, with adjacent logs and exact asset hash. Verified the positive 9999999999999999.1111 XOF and separate negative -5.0001 XOF. Import and Compare remained present; neither submitted a transaction.

## Self-review against the guide

The two exact figures use decimal-string formatting and explicitly show the ISO. No all-bank or all-currency net is shown. The separate treasury ledger rows retain their pre-existing whole-unit display; the exact panel is clearly labelled. No document overflow observed on either checked size. The chart and mapping evidence is the currently configured chart; no historical configuration is inferred.

## Data

No application migrations, seeders, posting, or bank data writes. Test fixtures are isolated from elcomware and elcomware_freshcheck.

## Speed

One scoped PostgreSQL statement only for the position; regression asserts query count. No new index, queue or cache. Existing Banking queries are unchanged.

## Questions and gaps

No forecast, statutory cash-flow calculation, official reconciliation or Overview cash-headline changes. The service supports a bounded cutoff and the existing Banking route supplies today; no historical date-picker is added in this slice. A separate design can reuse the same explicit classification in Overview without weakening its report guards.
