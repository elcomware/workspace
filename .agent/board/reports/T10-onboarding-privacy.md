# T10 · Protect onboarding milestones

## What I did

The existing onboarding HelpTip says that a person sees their own plan, those they manage and milestones assigned to them. The page payload instead carried every plan and task note to every organisation member. A test using synthetic members and two plans failed because an unrelated volunteer received two plans when none should be visible.

The server now supplies full plan details only to existing People/Access managers, the employee, their direct manager and the named plan owner. An assigned colleague gets only their own milestones; an unrelated member gets no plan or notes, even with the direct record URL. The shared People response also omits delivery-task data for users who cannot assign tasks, since only that authorised Team screen uses it. The UI uses the same participant rule for progress/status, including a non-null employee requirement for direct-manager matching; an unlinked volunteer is not mistaken for a manager. Partial viewers see their assignment progress, not a misleading whole-plan status. Existing task update permissions and employee/manager/owner responsibilities are unchanged.

## Checks

The response regression failed red (2 plans vs expected 0) and passed green: unrelated volunteer, assigned volunteer, employee, plan coordinator, direct manager and executive. 86 assertions.

| Check            | Result                                        |
| ---------------- | --------------------------------------------- |
| Pest parallel    | 267 passed; 3,395 assertions; 1 skipped       |
| TypeScript       | Exit 0                                        |
| npm check        | 529 formatted, 367 linted, no warnings/errors |
| PHPStan          | 0 errors                                      |
| Pint             | Passed                                        |
| Module isolation | 0 refs                                        |
| Token audit      | TOTAL {} dry run                              |
| Client and SSR   | Production builds completed                   |

## Screenshots and browser

Real Chromium phone at 390, disposable PostgreSQL. A seed fixture created an extra private owner milestone alongside the existing assigned milestone. An unrelated volunteer received no onboarding plans/tasks; direct record access showed the unavailable state. The Operations Officer saw exactly the assigned milestone, changed its status to Done with a synthetic note via the actual form, then reloaded and saw the saved progress. The executive owner could still see both tasks and their notes. No real HR data was used. Private QA screenshot: onboarding-own-milestone-mobile.png.

## Self-review

No new permissions or data migrations. Existing member/employee relationships and documented onboarding HelpTip define access; scope is enforced in the server payload and the UI's partial progress matches it. Maintains all existing write authorization rules.

## Data

Only fictional fixtures, no actual employee notes or personnel records.

## Speed

Unrelated plan rows are excluded by the query; partial plans serialize only assigned milestones. Unrelated users no longer load the delivery portfolio snapshot for People. No production benchmark claimed.

## Questions and gaps

The project-wide security and localisation review is not complete. The existing employee leave-request form has a separate authorization/usability gap, and other onboarding screen text is still due for complete translation. No production hosting change.
