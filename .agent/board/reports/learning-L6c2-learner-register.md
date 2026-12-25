# L6c2 — Staff learner register

## Delivered

- Manager-only staff navigation and shared DataTable, compact four summary cards, server search, independent grant-state filter, page size 10/20/50, current-page CSV and direct completion/transcript links.
- Actual enrolment count, currently active access, expired access and immutable completion record count are separate facts. No duplicated user accounts, unsupported grades or certificate-validity claims. No email, answers or correction reasons are returned.
- Tenant-scoped queries and neutral row projection. Records are enrolments, not unique people; a person may have multiple courses.

## Verification

- Local suite: 1,020 passed, 22,862 assertions, 124 skipped. PHPStan, Pint, TypeScript, formatter/lint, module isolation (0 references), EN/FR 6,772 translation keys passed.
- Actual PostgreSQL fresh schema: 23 tests, 644 assertions; zero missing foreign-key indexes. Three service queries for both 2 and 32 enrolments, bounded 20-row response, name/state filter, foreign organization isolation and facilitator denial.
- Real staff browser: synthetic register shows six enrolments, five active, three completion records, one suspended. Actual status-dropdown and search interactions navigated to the filtered URL and matching learner. Twelve responsive screenshots EN/FR, light/dark, 1440/1180/390, no browser errors or overflow. Adjusted desktop summary cards to a single compact row.

## Remaining

Paid eligibility/reservation and distinct participant, cohort scheduling/attendance, combined portal document registry, operational retention and backup. No production data or deployment.
