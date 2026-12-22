# T10 · Make employee leave requests work

## What I did

The employee's Annual leave screen showed a request form, but its endpoint rejected every non-People-manager with 403. It also defaulted an unlinked volunteer to the first employee in the directory. The user asked for working, role-aware workflows rather than dead controls.

Existing People managers can still submit for staff. A member with the existing approval-request permission can now request only their own linked active employee record in the authorised organisation. No new permission code or grant; a volunteer lacking that permission, a different employee and a former employee are refused. Independent decision policy is unchanged. The server also enforces the existing form's inclusive date-span and overlapping nondeclined request rules under a per-employee transaction lock, rather than relying on a browser check.

The screen uses the shared Panel for concise, bilingual explanations when there is no linked employee, no configured leave type or no request permission; no fabricated default employee or leave category. Other existing leave labels and controls were not redesigned in this slice.

## Checks

Test-first red: own employee's request returned 403. Second red: an overlapping request passed instead of returning validation errors. Both green, including the month/date span, other employee, no approval-request permission, former employee and existing People manager. Independent review identified a positive subprecision value that rounded to zero at storage. A further red/green regression now validates the normalized six-place value before creating the approval, and proves no approval or record is created for 0.0000001 days. Fifteen assertions.

| Check            | Result                                          |
| ---------------- | ----------------------------------------------- |
| Pest parallel    | 268 passed; 3,410 assertions; 1 skipped         |
| TypeScript       | Exit 0                                          |
| npm check        | 531 formatted, 367 linted; zero warnings/errors |
| PHPStan          | 0 errors                                        |
| Pint             | Passed                                          |
| Module isolation | 0 refs                                          |
| Token audit      | TOTAL {} dry run                                |
| Client and SSR   | Production builds completed                     |

## Screenshots and browser

Real 390px Chromium against disposable seeded PostgreSQL. Operations Officer opened their own request, submitted two fictional days and a QA note, reloaded, reopened and saw Requested. Unlinked volunteer saw the no-record explanation and no request form. The executive owner separately opened the pending request and approved it through the actual decision form; the employee reloaded and saw Approved. The employee screen had no horizontal overflow. Only a synthetic leave category was configured in the isolated fixture; no statutory entitlement, rate or production record was invented. The first browser test passed submission/reload but timed out on a too-strict accessible label selector for Decision; the fresh run selected the actual control by its name and the full flow passed. After the storage-precision review fix, a fresh complete browser rerun also passed. Private evidence: own-leave-request-mobile.png, volunteer-leave-empty-mobile.png, leave-owner-before-decision.png.

## Self-review

Authorisation now matches the existing self-service form without granting another person's workflow access. Existing People managers and decision separation retained. Date and overlap invariants match the current form and are server-enforced. Broader accrual/calendar and country-rule validation remain separate; no legal calculation has been asserted.

## Data

Disposable fictional test records only. No actual leave request or HR approval made.

## Speed

One scoped employee query for the non-manager, scoped overlapping leave lookup within the existing transaction. No production benchmark or new migration.

## Questions and gaps

Other workspace localisations and UI polish, statutory leave setup/availability, and additional production-readiness checks remain. No production hosting claim.
