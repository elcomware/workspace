# T07c UI · Reviewed payroll estimates

## What I did

Connected Payroll’s existing estimate desk to employer and component review, fiscal-year activation
and revocation, and saved estimate history. Employer records are selected from an authorized
discovery response; the UI uses the server’s financial fiscal boundaries, separate from actual
pay periods. It distinguishes review from explicit activation and uses the saved year on historical
records. Employer review has a specific title in English and French; tax and parameter review retain their existing title. The legacy example preview exists only with its original explicit development capability
and an unavailable PostgreSQL feature; no hidden fallback after a reviewed calculation fails.

## Checks

- Full TypeScript, six-path formatting, whitespace and combined frontend build 33396 passed.
- Disposable PostgreSQL with production-mode Chromium: English desktop and French dark 390,
  exact employer and parameter requests/approvals, both independently activated in a July-to-June
  financial year, Payroll Officer estimate saved with no Access actions, newer calculation refused
  after employer revocation, exact fiscal filter and reload preserve the record, ordinary member 403,
  zero JavaScript errors and no phone viewport overflow.
- Database readback: one reviewed estimate at 12.3608 XOF; one employer revocation; zero parameter
  revocations, pay runs, payslips or journals; original contract base 100.1234 XOF unchanged.

## Screenshots

- `payroll-employer-review-fr-dark-390.png`: reviewed employment relationship, no raw citation or
  rounding controls.
- `payroll-employer-activation-fr-dark-390.png` and `payroll-parameter-activation-fr-dark-390.png`:
  separate recorded activation windows and financial year.
- `payroll-estimate-history-en-1440.png`: permission-scoped estimate and immutable history.

## Self-review against the guide

No new navigation or generic approval action. Employer-bound context shows contract and version
facts, not the stored source hash or terms commitment. Requests and actions are private, tenant and
role checked by the backend. The display does not assume that a recorded activation guarantees
eligibility for a calculation. Buttons and explanations remain contextual and concise.

## Data

No migration, dependency, default rate, production data, external mail or official payroll artifact.
All figures and source records in evidence are from a disposable test database.

## Speed

Discovery returns bounded, cursor-paged employer, parameter and contract choices. One selected
contract loads its scoped history, and an exact version loads activation state only on demand.
Saved history is fiscal-start filtered and cursor paginated.

## Questions and gaps

This is one reviewed draft component estimate, not an official pay run or a declaration. No generic
employer approval deep link or notification is supplied in this slice.
