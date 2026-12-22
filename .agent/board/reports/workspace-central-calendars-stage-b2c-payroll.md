## What I did

Reviewed draft payroll discovery, activation and estimates use the employer entity’s date-effective accounting year. Company reporting years, employment terms and payroll run periods stay separate. An unconfigured entity keeps its existing fiscal month; a confirmed history is never guessed for an older date.

A new internal-use estimate requires both recorded activations to match the same authoritative year and to cover the whole assessment span. Discovery shows a precise reason when the date is unrecorded or outside the current accounting year, without hiding existing estimate history. The activation dialog uses the server’s prospective year for the version, independent of the assessment filter. Revocation and history show their recorded dates.

## Checks

- The discovery test first reproduced a confirmed year ending 30 June being displayed as ending 31 December. The activation-state regression first showed no prospective window when a historical assessment was selected.
- Full Payroll feature suite: fresh PostgreSQL 12 passed, 625 assertions; SQLite 11 passed, 370 assertions, with one expected PostgreSQL-only skip. Original scope, independent review, protected authority, fiscal date, frozen history, revocation and artifact safety assertions are retained.
- Scoped Pint, PHPStan (zero errors), configured frontend formatting and diff check passed.

## Screenshots

- `payroll-cross-year-en-1440.png`: the selected next accounting year is shown; the existing July–December estimate remains recorded under its original dates with no new estimate action.
- `payroll-unknown-year-fr-dark-390.png`: French recovery for an older date with no recorded fiscal year.
- `payroll-employer-activation-fr-dark-390.png`: the approved activation uses the prospective December cutoff while the historical assessment is selected.
- `payroll-estimate-history-en-1440.png`: independently reviewed, internal-only synthetic estimate (12.3608 XOF).

Actual Chromium, deployment-mode assets `payroll-CE9twa3O.js` and isolated PostgreSQL: both exact independent reviews/activations, EN desktop and FR phone, scoped denial, revocation and stale-store rejection passed. No page errors or phone overflow.

## Self-review against the guide

The application uses its shared accounting date contract and shared formatting. Existing authorization and employer/version precedence are unchanged. Unknown dates do not enable activation or calculation, and do not prevent authorized users from reading or revoking an existing activation.

## Data

No migration, transition, payroll run, payslip, employment term or ledger change. Successful new internal-use activation records freeze their dates; saved estimates and revocations are unchanged. Validation was run on disposable synthetic databases.

## Speed

Discovery resolves the scoped accounting window once per response rather than once per candidate. Existing Payroll dashboard query counts stayed 11/11/11 with 3/23/103 fixture records.

## Questions and gaps

This does not schedule an accounting-calendar change. That is a separate write flow after consumer migration and independent review.
