## What I did

Purchase orders can be saved as drafts before selecting a reviewer. Submission requires an active, verified, independent eligible Operations reviewer. The reviewed order and lines are bound to the decision; submission and review are serialized under locks. The generic approval route cannot decide this protected purpose. Unknown historical approvals are not reassigned; draft orders are excluded from pending Process Health.

- Operations: new submit action, protected review controller, register and responsive review page; exact supported quantity and price strings.
- Access: typed approval service, protected purpose constraint and immutable decision binding; existing approval authority retained.
- Shared navigation hides procurement from staff outside the existing organization-wide Operations or Access permission.

## Checks

| Check                | Command                                                                       | Real final output line                                                               |
| -------------------- | ----------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| PostgreSQL           | procurement review, FinanceAndOperations, numbering and Process Health suites | 18 passed, 163 assertions                                                            |
| SQLite               | initial combined scope                                                        | 17 passed, 158 assertions                                                            |
| SQLite               | precision and input regression                                                | 6 passed, 96 assertions                                                              |
| PHPStan              | scoped new/changed PHP sources                                                | errors: 0                                                                            |
| Chromium             | actual synthetic workflow build 10522                                         | PASS actual synthetic draft→submit explicit reviewer→review approval, no JS/overflow |
| Concurrency          | two independent PostgreSQL submission and decision workers                    | one submitted / one stale; one approved / one stale; one step and one event          |
| TypeScript and build | npm run types:check and npm run build:ssr                                     | exit 0                                                                               |

Repository-wide Actions pending at report writing.

## Screenshots

Private test evidence: procurement-review-browser/ procurement-draft-en-1440.png, procurement-reviewer-picker-en-1440.png, procurement-review-en-390.png and procurement-approved-fr-390.png. Confirmed real independent selection and approved result. A shared dialog-centering correction is tracked separately; no fake workflow controls.

## Self-review against the guide

Compact review controls, existing shared Combobox, concise bilingual status and reason prompt, exact per-order review total. New reviewed lines do not round through binary floating point. Existing register-wide totals are legacy and require separate exact multi-currency improvement.

## Data

Two additive migrations: allow unsubmitted draft and protected procurement purpose. Fresh isolated synthetic PostgreSQL only. Existing purchase order history stays intact; no account postings, supplier payments, or external communications.

## Speed

Scoped lock and bounded reviewer choices. No new cache or queue. Existing Process Health query budgets retained.

## Questions and gaps

No general procurement approver assignment is invented. A missing reviewer leaves drafts available. Supplier payment, inventory receipt and invoice matching are outside this decision flow.

### Independent review corrections

The reciprocal two-order case now locks both active scoped member rows in ascending identity order. Two concurrent synthetic PostgreSQL workers chose each other independently: two distinct approvals and one assigned step per order. A protected procurement review is no longer advertised with a non-actionable generic approval CTA; pending counts remain truthful and the dedicated Procurement register is actionable.

| Check                      | Command                                                                      | Real final output line             |
| -------------------------- | ---------------------------------------------------------------------------- | ---------------------------------- |
| SQLite                     | ProcurementApprovalWorkflowTest                                              | 3 passed, 43 assertions            |
| PostgreSQL                 | ProcurementApprovalWorkflowTest, FinanceAndOperationsTest, ProcessHealthTest | 8 passed, 128 assertions           |
| PostgreSQL reciprocal race | two distinct orders, reciprocal reviewer assignment                          | orders:2, approvals:2, steps:[1,2] |
| PHPStan                    | ProcurementApprovalDirectory and ApprovalQueue                               | errors: 0                          |
