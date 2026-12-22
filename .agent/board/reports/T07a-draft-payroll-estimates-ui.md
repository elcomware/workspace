# T07a · Draft payroll estimates in Payroll

## What I did

Added one permission-gated entry point from Payroll and slips to a separate estimate desk. The existing official voucher, approval, payment and payslip flows are unchanged. The desk displays the selected employer entity and date, finds only eligible contracts, and lets an organisation administrator record an explicit employer for estimates without modifying the employment contract.

Authorised payroll managers can record dated fixed-amount or percentage parameters with a source and see recent versions. An unconfigured parameter is different from an explicit zero. The preview displays one component and the stored contract base in the original currency, with the assessment date and source. It does not show net pay, make a voucher or claim statutory verification.

## Checks

- Exact backend: PostgreSQL 17 passed all 3 focused tests (132 assertions); SQLite passed 15 People tests (526 assertions) with one PostgreSQL-only large-precision test intentionally skipped.
- Client TypeScript exited 0. Vite+ checked all 3 touched UI files with zero warnings/errors, CSS token audit printed `TOTAL {} dry run`, and `git diff --check` passed.
- Actual Chromium and PostgreSQL synthetic rehearsal: an administrator recorded a contract employer and fixed/percentage versions; the result kept all 16 integer and 4 fractional digits, and the explicit zero remained distinct from missing setup. Switching to another entity removed the prior result and eligibility. A payroll manager could estimate but received 403 for employer recording. An ordinary member lacked the UI and API access.
- Actual French dark Chromium at 390 and 320 px kept the complete result visible with no horizontal viewport overflow.
- The same isolated PostgreSQL fixture was opened through a production-mode app. The preview control and synthetic options were absent; a direct authenticated preview request returned HTTP 422 with no amount, and no synthetic policy or eligible contract was returned in setup.
- The client and server production build completed. See the exact pull request for hosted checks.

## Screenshots

Actual local browser evidence: `payroll-estimates-desktop-1440.png`, `payroll-estimates-fr-dark-390.png`, `payroll-estimates-fr-dark-320.png`, and `payroll-estimates-production-blocked-1440.png`. The run log is `payroll-estimates-browser-run.log`.

## Self-review against the guide

One temporary desk within Payroll, no duplicate sidebar or altered official workflow. Forms use short help, visible scope and explicit provenance. The result displays exactly what the server returns as text with a currency, not a recalculated client total. No payment, export or publish action is offered.

## Data

The rehearsal used isolated PostgreSQL and synthetic contracts, sources, parameters and amounts. Database snapshots of official employment contracts, pay runs, vouchers and lines were identical before and after. The only new audit records were one draft employer assertion and two parameter versions. The temporary database and synthetic storage were removed. Nothing was deployed, sent or paid.

## Speed

The scoped estimate data is requested only after entering the estimate desk, with cancellation for outdated scope loads. The estimate result is stateless and does not rebuild the official Payroll register. No production load benchmark was run.

## Questions and gaps

This is a development-only component estimate, not a production or statutory calculation. No real rates or defaults were added. No proration, rounding, currency conversion, net pay, remittance or payroll compliance is inferred. Verified production parameters remain an explicit future activation gate, not a front-end toggle.
