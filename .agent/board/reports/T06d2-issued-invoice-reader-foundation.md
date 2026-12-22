## What I did

Added an empty issued-invoice tax snapshot table for exact historical Finance readouts. There is no app writer, route, seed, posting, or issue/payment integration. The Finance billing projection can identify a synthetic frozen issued record separately from earlier invoices calculated from their existing lines.

- One scoped snapshot per organization and invoice must point to the exact same-entity, same-invoice draft application. PostgreSQL checks positive net, nonnegative tax, and gross equals net plus tax.
- The reader verifies the frozen reference, date, currency, entity, exact linked application and existing receipt scope. It does not consult current rates, policy activation or the current fiscal calendar for an already-issued record.
- Existing received and remaining amounts are calculated without rounding down to two decimals on a frozen row. Inconsistent evidence, overpayment, mixed currency or a frozen marker on a database that cannot guarantee precision is unavailable, never silently converted to a legacy value.
- On PostgreSQL, legacy rows get a separately tagged display calculation using the existing two-decimal total/tax convention; the preexisting float props and existing legacy outputs were not changed. This projection is not used by settlement, posting, the client portal or portfolio totals.

## Checks

| Check                                                             | Actual output                                                                              |
| ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| Test first                                                        | SQLite failed on the missing additive snapshot table.                                      |
| Dedicated PostgreSQL 17, reader plus existing Finance regressions | 17 passed, 631 assertions. Index check: 0 missing foreign-key indexes.                     |
| In-memory SQLite                                                  | 9 passed, 340 assertions; 5 intentional PostgreSQL-only skips.                             |
| Scoped Pint / PHPStan                                             | Passed; 0 static analysis errors.                                                          |
| No writes on read                                                 | Actual query capture recorded only SELECT statements and a single batched snapshot lookup. |

Synthetic PostgreSQL read returned `9999999999999999.1110` gross and a `9999999999999999.1109` balance after a `0.0001` receipt. The amount was unchanged after revoking the original activation and changing the calendar. Separate checks refuse a different invoice's application ID, mismatched receipt currency, and altered issued reference. The old numeric billing projection remained unchanged throughout the read fixture.

## Screenshots

Backend scope only; the read-only register and print presentation is a separate client snapshot.

## Self-review against the guide

The project already supplies organization-scoped billing records. The new query is additionally scoped by tenant/invoice; it validates rather than hides a mismatched entity marker. The snapshot contains no raw citation or private review text in its display payload. Existing public routes and issue/payment actions were not modified.

## Data

All nonempty snapshot rows were explicit fixtures in isolated databases. The application contains no producer, default data or enablement of real issued records.

## Speed

One batched snapshot lookup across the existing billing rows. Existing line, allocation and payment queries are reused. No external calls, cross-module writes or hidden calculation jobs.

## Questions and gaps

This foundation does not create or activate a real issued invoice. Issuance, exact settlement, consumer wiring, and the full release/walkthrough are still gated. Existing legacy office and client values are unchanged. A synthetic frozen amount is not a posted journal entry.
