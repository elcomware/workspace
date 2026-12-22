## What I did

Added one version-scoped UI shared by the existing Finance tax settings history and Payroll parameter history. The requester chooses from the server’s filtered eligible reviewers, enters an assessment date and short source edition, and explicitly selects the rounding method. Assessment basis comes only from the existing version’s recorded treatment/method, not from an invented jurisdiction rule. The assigned reviewer sees the immutable bound snapshot and can separately confirm an approval or rejection. The screen does not imply legal compliance or turn on production estimates.

Source: `resources/js/components/v11/{FinancialConfigurationReview.tsx,financial-configuration-review.css}`; `Modules/Finance/resources/js/Components/finance/InvoiceTaxEstimate.tsx`; `Modules/Payroll/resources/js/Components/payroll/EstimateDesk.tsx`. EN/FR map handed to root for the merged catalogs.

## Checks

- Full `npm run types:check` exited 0. Scoped formatting and whitespace checked.
- Actual compiled production-mode Chromium on a fictional scratch workspace: requester saw exactly one independently eligible verified Access manager (no self, author, or non-Access entry), made both requests (HTTP 201 pending), could not decide. Assigned reviewer opened exact versions, cancelled and reconfirmed, then approved tax and rejected payroll (HTTP 200); requester reopened both terminal outcomes with no new actions.
- General Access page served both pending approvals for the assigned reviewer, but every generic step had `can_decide=false` and no source edition present. Regular user received HTTP 403. Production estimate flags were false in all four review writes.
- French dark mobile at 390px had no horizontal overflow or browser errors; body-mounted modal visited directly through each actual settings history. Scratch SQLite readback confirms both original sources remain unverified; zero invoices, journal entries, pay runs or payslips.
- Related backend PostgreSQL protection and tenant/role tests are documented separately. Browser QA does not certify production deployment or statutory correctness.

## Screenshots

- `tax-request-1440.png` and `payroll-request-1440.png`: exact fictional settings and explicitly selected reviewer/evidence.
- `tax-review-fr-dark-390.png` and `payroll-review-fr-dark-390.png`: terminal snapshots, in French dark mode.
- `browser.log` and `db-readback.txt`: observed responses and final synthetic state.

## Self-review against the guide

Contextual history actions only, no duplicate nav. Uses native modal with shared Button/StatusChip, compact theme tokens and exact locale formatter. Numeric values remain strings, no guessed approval, methods, rates or defaults. Server flags own permissions and request/decision state.

## Data

All record holders, source documents and figures were fictional; temporary SQLite only. No real rates, documents, outbound mail, deployment, owner finance/payroll changes, or statutory claims.

## Speed

One scoped read when opening an exact version, then one scoped write returning fresh state; no new request on every history row or broad roster download. No dependency added.

## Questions and gaps

First slice opens recent versions from existing histories, not an all-time approval inbox. Generic protected approvals stay nonmutating. The agreed exact-version deep link can follow separately; no notification or production activation is inferred.
