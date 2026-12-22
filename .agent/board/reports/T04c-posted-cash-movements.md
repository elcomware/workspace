## What I did

Replaced the inferred cash-flow sketch with a read-only management report of posted cash-account
movements. It is not a statutory cash-flow statement and does not assign operating, investing or
financing categories.

- `Modules/Finance/app/Services/PostedCashMovements.php` uses tenant/entity, inclusive date and
  posted status, exact decimal values and the selected tracked-entries currency guard. Eligible
  accounts are stored cash/petty-cash roles or explicit same-entity/currency bank bindings to suitable
  debit-asset leaves. No eligibility inferred from class, account prefix, or balance sheet bucket.
- Gross amounts separate simple paired noncash movements, exact internal pairs and unresolved
  movement. Both legs of internal transfers count as gross movement but cancel net. Clearing,
  overdrafts and complex or unknown counterparts stay unresolved; archived accounts remain historical.
- `Modules/Finance/app/Http/Controllers/PostedCashMovementsController.php` and the two Finance
  routes add matching JSON/CSV scopes, active member access, strict dates, and export formula defence.
- `PostedCashMovementsSection.tsx`, `ReportsSection.tsx` and `FinancialHealth.tsx` preserve the
  old deep link, show actual totals and ledger drilldown, remove the inferred cash-flow chart and
  activity print figures, and replace the Health cash tile with a link to the posted report.
  Legacy ratios are labeled estimates and inferred operating cash-flow ratio proxies are omitted.

## Checks

| Check                                         | Command                                                                                | Real final output line                                                                                                                                                                                      |
| --------------------------------------------- | -------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SQLite focused service/HTTP                   | `php artisan test --compact Modules/Finance/tests/Feature/PostedCashMovementsTest.php` | `{"tool":"pest","result":"passed","tests":4,"passed":4,"assertions":53,"duration_ms":3168}`                                                                                                                 |
| Disposable PostgreSQL 17 focused service/HTTP | Same suite on isolated `cash_movement_synthetic`                                       | `{"tool":"pest","result":"passed","tests":4,"passed":4,"assertions":53,"duration_ms":6969}`                                                                                                                 |
| PostgreSQL index audit                        | `php artisan db:index-audit`                                                           | `Missing foreign-key indexes: 0`                                                                                                                                                                            |
| Scoped PHPStan and Pint                       | Changed PHP files                                                                      | `{"tool":"phpstan","result":"passed","errors":0}`; `{"tool":"pint","result":"passed"}`                                                                                                                      |
| TypeScript                                    | `tsc --noEmit --incremental false`                                                     | No output, exit 0                                                                                                                                                                                           |
| Scoped VP validation                          | Three changed TSX files                                                                | `pass: Found no warnings or lint errors in 3 files`                                                                                                                                                         |
| CSS token policy                              | No CSS modified                                                                        | Not applicable                                                                                                                                                                                              |
| Whole-repository/database gates               | Hosted CI, owner migration, media doctor                                               | Not run by this lane                                                                                                                                                                                        |
| Actual browser                                | Isolated PostgreSQL and fresh combined client assets                                   | `PASS EN 1440/390: Health link, old deep link, exact internal/unresolved, CSV, period change, currency blocked`; `PASS FR dark 390: localized posted view, internal/unresolved, exact CSV and no overflow`. |

The maximum-date regression first produced `0.0000` instead of `17.1235` on SQLite.
The corrected DATE comparison covers an ordinary posting, an inclusive ordinary endpoint and a
posting on the maximum ISO date without increasing the year. The browser endpoint does not offer
future dates. JSON and CSV fail closed on scoped mixed currency; no attachment is sent on failure.

## Screenshots

Actual Chromium screenshots (rebuilt finance bundle): `cash-1440-en.png`, `cash-390-en.png`,
`cash-390-fr-dark.png`, `cash-currency-390-en.png`. All were inspected; no horizontal overflow.
The shared mobile statement pattern wraps longer row labels into several lines; all values remain
readable. The mixed-currency capture shows no misleading figures or download action.

## Self-review against the guide

Reused the shared Panel, DateField, HelpTip, currency notice and responsive statement table pattern;
no navigation duplication or CSS values added. ISO currency appears with its selected period;
values stay as decimal strings. Legacy Health and other remaining non-posted activity reports
remain separate and do not substitute for this result.

## Data

No migration, seed change or data writes by the report. Tests seeded synthetic SQLite and a private
local PostgreSQL cluster. No owner database, real finance records, mail or external services.

## Speed

No new indexes, queues or caches. One scoped journal cursor traverses eligible posted entries and
uses tenant/entity/date plus journal-line keys; in PHP only the current entry group and account
summaries are retained. No per-row queries or synthetic calculations in the client.

## Questions and gaps

Cash movements are not statutory cash flows, an opening/closing reconciliation, or a reliably
inferred operating/investing/financing split. No foreign exchange conversion is attempted. Account
eligibility comes from the current stored identification; an unknown treasury account is not
invented as cash.
