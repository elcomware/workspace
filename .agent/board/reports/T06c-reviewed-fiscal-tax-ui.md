# T06c UI · Reviewed tax estimates by fiscal year

## What I did

Added a version-level activation and revocation surface inside Finance invoice settings and saved
estimate history alongside the existing invoice actions. The selected entity’s actual fiscal
start bounds proposed use dates; the server’s saved year interval is displayed on existing records.
The activation status describes the record, not a guarantee that a particular calculation qualifies.
An issued invoice can open saved history but cannot record a new estimate.

## Checks

- TypeScript, scoped formatter and whitespace passed; combined client build 99436 exited 0.
- Actual production-mode Chromium and disposable PostgreSQL: independent approved review, French
  dark 390 activation against a July-to-June year, EN Finance Officer denied activation but able
  to record, exact XOF 100.1234 + 17.1445 = 117.2679, revoked recalculation denied with 422,
  record kept and visible after fiscal filter and reopen. The explicit issue action produced a numbered invoice, and its scoped history remained read-only. No browser errors.
- Database readback: one reviewed estimate and one revocation, zero legacy estimates, journals and
  payments in the fixture.

## Screenshots

- `reviewed-activation-fr-dark-390.png`: exact authorized activation, source and frozen year.
- `reviewed-estimate-en-1440.png`: saved split amounts, compact filter and version citation.
- `reviewed-issued-history-en-1440.png`: frozen estimate after explicit issue, no write action.

## Self-review against the guide

All changes are contextual, not new shell destinations. Source, effective dates, original fiscal
year and amounts remain visible; no environment warning banner or official tax application is
implied. The reviewer authorization and calculation eligibility are still decided by the existing
private server endpoints. Disabled calculation does not hide historical estimates.

## Data

No schema or rate changes in this UI slice. Source is a normal reference citation in a disposable
fixture; no demonstration rates, initials, customer data, or policy settings were shipped.

## Speed

One version detail is loaded after selecting its action, not for every history row. Saved estimates
are server-paginated by cursor and optional exact fiscal-start date. No shared cache added.

## Questions and gaps

This UI uses the independent reviewed internal estimate workflow; official invoice calculation and
posting are unchanged. Equivalent reviewed Payroll employer and component controls are separate.
