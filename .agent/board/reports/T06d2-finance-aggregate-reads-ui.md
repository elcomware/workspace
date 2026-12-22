## What I did

Extended the frozen issued reader through the Finance invoice register, ageing, project balances, receipts, and overdue attention card. A selected scope with a frozen invoice uses validated decimal strings. Unavailable evidence or mixed currencies suppresses the affected subtotal instead of showing a partial value.

- Finance components under Modules/Finance/resources/js/Components/finance: exact decimal aggregation, display and CSV adapters without touching any draft, issue or payment actions.
- Modules/Finance/resources/css/finance-reviewed-read-totals.css: scope the near-limit amount layout to reviewed totals.

## Checks

| Check                         | Command                                                                            | Real final output line                      |
| ----------------------------- | ---------------------------------------------------------------------------------- | ------------------------------------------- |
| PostgreSQL                    | Scoped issued billing feature suite                                                | Tests: 18 passed (679 assertions)           |
| SQLite                        | Scoped issued billing feature suite                                                | Tests: 6 skipped, 9 passed (340 assertions) |
| Format                        | vp fmt --check on scoped client source                                             | All matched files use the correct format.   |
| Whitespace                    | git diff --check                                                                   | Exit 0                                      |
| Combined desktop build        | Root build 74414                                                                   | Exit 0; finance-Pn9V_cli.js                 |
| Combined phone build          | Root build 17502                                                                   | Exit 0; finance-UUtqsgdf.js                 |
| Chromium 1440/1180 EN/FR      | Loopback PostgreSQL fixture; actual Invoices/Overview routes                       | errors:[] in all four cases                 |
| Chromium 390 EN light/FR dark | Same fixture; actual project card, receipt, overdue, mixed/invalid and denied role | memberStatus:403, errors:[] in both locales |

Chromium verified overall outstanding and ageing 10000000000000024.2309 XOF. The project filter independently showed 9999999999999999.1109 XOF outstanding and 10000000000001233.1110 XOF billed. The receipt was 0.0001 XOF. Mixed USD/XOF and invalid evidence both suppressed the affected subtotal; the ordinary member kept the invoice rows without the protected amounts in the prior desktop route. The final phone build ran with the independent concurrent read gate and returned HTTP 403 before that projection; the broad gate is not part of this change.

## Screenshots

Gallery: workspace-resume-evidence/finance-issued-invoice-reader/finance-aggregates-browser/index.html. EN/FR register, project balances, receipts, overdue overview, invalid evidence and mixed ISO; raw exact build screenshots and logs are in build74414-desktop and build17502-phone. The earlier pre-visual-correction folder is historical only.

## Self-review against the guide

Corrected ageing cards show the label and value on separate rows. The phone project card shows invoiced, outstanding and received, and the receipt card shows its exact amount. Desktop Issued badges can still wrap with near-limit fixture values; no financial digits or labels are clipped in the checked screens. Exact values and new unavailable/mixed reasons are localized. Existing Sales invoices and Project balances labels remain English in FR; no broad legacy translation change was made.

## Data

No migration or seeder in this client slice. Browser writes were fixture preparation and restoration in the dedicated synthetic PostgreSQL database. Nothing was run on elcomware or elcomware_freshcheck.

## Speed

No new indexes, network requests, queues or cache. Frozen amounts are aggregated client-side from the role-scoped data already returned; the backend report records the focused query checks.

## Questions and gaps

No writer, public route, issue/pay/settle path or ledger changes. Portal, Reporting, Integrations, invoice issuance and settlement are not delivered by this scope. The unpublished foundation is not a configured issuance workflow.
