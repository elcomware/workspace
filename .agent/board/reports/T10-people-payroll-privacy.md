# T10 · Protect employee and payroll records

## What I did

During the actual browser review, a synthetic volunteer without an employee record received three other employees' employment contracts and two other employees' payroll vouchers in the page payload. This is a production-blocking confidentiality defect, independent of navigation. No real employee data was accessed.

The People directory remains available to members. Employment contracts, private leave requests and leave balances are now supplied only to the employee and existing People/Access managers. Payroll returns the existing finance/payroll/Access managers' register, while ordinary employees receive only their own approved or paid vouchers, filtered by the existing membership on their employment contract. A volunteer without a linked contract receives none. Ordinary responses no longer contain organisation-wide run totals, contract previews, components, employer-cost lines or private internal approval notes. Employee cash lines, net pay and opening one's own published payslip remain functional. No permission grants, legal rates, schemas or payment actions were changed.

## Checks

Test-first: the actual Inertia response regression failed on the unexpected second employment contract. It now exercises employee, unlinked volunteer, People manager and Finance Officer, including own approved/other paid/draft vouchers, own/other leave and balance records, excluding private reviewer notes and employer lines. 112 assertions passed.

On the cloud verification checkout (includes the independent People navigation change; this branch contains only the privacy services and test):

| Check            | Result                                          |
| ---------------- | ----------------------------------------------- |
| Pest parallel    | 265 passed; 3,307 assertions; 1 skipped         |
| TypeScript       | Exit 0                                          |
| npm check        | 527 formatted, 367 linted; zero warnings/errors |
| PHPStan          | 0 errors                                        |
| Pint             | Passed                                          |
| Module isolation | 0 refs                                          |
| Token audit      | TOTAL {} dry run                                |

No frontend source changed in this slice. Exact branch hosted checks will run separately.

## Screenshots and browser

Disposable seeded PostgreSQL; actual signed-in Chromium at phone size. Both synthetic test vouchers were marked approved in the scratch fixture only, to prove another person's approved voucher remains inaccessible. Before the fix a volunteer had three foreign contracts and two foreign vouchers. After the fix:

| Role                         | People contracts | Payroll vouchers |      Other pay vouchers |
| ---------------------------- | ---------------: | ---------------: | ----------------------: |
| Unlinked volunteer           |                0 |                0 |                       0 |
| Operations Officer, employee |          1 (own) |          1 (own) |                       0 |
| Executive Director           |                3 |                2 | 1 (authorised register) |

Actual operations-officer screen opened its own payslip breakdown; employer cost was absent. Volunteer saw My payslips without records. Owner retained the payroll and approvals register. Synthetic screenshots retained privately.

## Self-review

Scoped before serialization and constrained ordinary payroll eager loading by own contract IDs and approved/paid status; the serialization loop also independently checks membership and publication state. Managers keep existing register access. Removed an unnecessary organisation-wide payslip count for ordinary users. People's internal contract query still supports shared job-title and reporting-line derivation, but salary fields are serialized only when permitted.

## Data

Fictional fixtures only. No real salaries, HR records, payroll preparation, approval or payment were performed. The checks do not determine statutory payroll correctness.

## Speed

Ordinary payroll no longer loads other employees' voucher lines, calculates their previews or queries the approval register. No production benchmark or changed index is claimed.

## Questions and gaps

Other People data deserves a separate response-scope review (onboarding assignments and task/leave UI behaviour, plus other modules' sensitive data). This bounded fix covers the proven employment terms, leave and payroll exposure; it is not a complete application security audit. Production hosting stays blocked until the wider readiness gates pass.
