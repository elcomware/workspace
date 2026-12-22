# T06/T10 · Confidential Finance and billing reads

## What I did

Added a Finance read gate for the workspace index, three management report JSON endpoints, and five
CSV exports. It recognizes existing organization-wide Finance management and the existing Access
management override. Denials occur before entity selection, initialization, or read projections.
Staff Finance navigation follows the same active organization. Reporting and Integrations skip
billing queries for staff without that permission. Reporting also conceals protected source choices,
saved reports, and runs, and independently denies protected create and execute requests. Authorized
Finance, non-financial Reporting, employee payslip self-service, and client Portal are separate.

## Checks

- Production-mode Chromium-authenticated HTTP baseline on disposable PostgreSQL: member, volunteer,
  Operations and Portal-only staff could retrieve private invoice/customer, bank statement reference
  and amounts, journal memo and amount, and CSV exports despite `canManage:false`. Their Reporting
  payload returned the synthetic 18,007.25 receipt and billing chart despite `links.finance:false`.
- Standalone invited client lacked staff Finance access and retained its own Portal project.
- Purpose-built red regression observed unauthorized Finance 200 and a protected Reporting source.
  After changes, disposable PostgreSQL passed 2 tests / 134 assertions. Full SQLite Finance feature
  scope passed 79 tests / 1,747 assertions, with 12 environment-specific skips.
- Final authenticated HTTP proof covered seven roles and fifteen Finance routes: four restricted
  staff roles returned 403 before sensitive data, Finance and Access roles retained 200, and the
  invited client retained its own Portal with staff routes returning 404. A linked Operations
  employee retained exactly one own approved slip, not the other employee’s; Finance and Access
  staff retained both. Reporting and Integrations remained available without restricted billing.
- Strict Finance page-query budgets remain intact; no assertions or limits were relaxed.
- Scoped Pint and PHPStan passed, and TypeScript passed on the frozen source.

## Screenshots

Frozen build 27433 passed actual Chromium at 1440 English (Finance) and 390 French (Operations).
The restricted Reporting screen omitted billing and the actual CSV omitted related column and
amounts; its non-financial charts and ordinary export worked. Finance retained both charts and exact
CSV data. Integrations Journey and System map exposed Finance links only for authorized staff.
No horizontal overflow or browser JavaScript errors. Private synthetic captures are
`reporting-finance.png`, `reporting-ops.png`, `ecosystem-finance.png`, and `ecosystem-ops.png`
in `t06-t10-role-audit`. Final build 10522 (manifest `6509acbfc0c475f6bc231a8dd57e4885eeb5e55a1064ba7c9c27d33a9233b05f`) rechecked the restricted 390px path against a disposable PostgreSQL fixture. `Factures et paiements` and the concise French restricted message replaced the inappropriate action instruction without reintroducing money, links, overflow or JavaScript errors. `final-browser-10522.log` and the refreshed `ecosystem-ops.png` capture this proof. Existing unrelated English body controls in the wider French screens were not changed.

## Self-review against the guide

Do not depend on UI visibility for confidentiality. The existing org membership check remains
first; explicit organization and membership permission context is checked before reusing the live
request snapshot, never the default navigation org. No cross-request cache or new role is introduced.
No invoice, payment, bank matching, or payroll mutation behavior changed.

## Data

No migration, fixture defaults, lockfile, or workflow changes. All test companies, users, receipts,
and transactions were created and discarded within isolated local fixtures.

## Speed

Finance reuses the request’s existing explicit-organization permission computation and retains the
original page-query thresholds. Restricted Reporting and Integrations avoid loading billing
movements rather than loading and blanking them.

## Questions and gaps

No supported read-only Finance role was found; the orphan Reporting link check for `finance.view`
had no corresponding permission or assignment. If needed later, add an explicit permission with a
separately reviewed read matrix, not implicit access for every member. This change does not redefine
non-financial sales/operations data, the independent Payroll permission model, or client grant scope.
