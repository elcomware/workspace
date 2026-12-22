## What I did

- InvoiceBillingReadAmounts verifies a legacy allocation's preloaded payment counterpart before that amount can enter a reviewed exact subtotal. Missing/mismatched account, currency, tenant, invoice or amount leaves the exact candidate absent. A reviewed selection then returns unavailable, while legacy-only display remains unchanged.
- InvoiceRegister suppresses Record payment and Draft reminder for rows marked issued_frozen or unavailable. Printing remains available, and genuinely legacy issued rows retain both actions.
- IssuedInvoiceTaxBillingReadTest covers otherwise matching legacy invoices with inconsistent payment currency or account, and a valid counterpart that restores the exact subtotal.

## Checks

| Check                 | Command                                                       | Real final output line                                                                                          |
| --------------------- | ------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| PostgreSQL RED        | Reader feature test filtered to finance_read_consumers        | expected unavailable, actual exact                                                                              |
| PostgreSQL GREEN      | Full IssuedInvoiceTaxBillingReadTest on disposable PostgreSQL | tests: 4, passed: 4, assertions: 80                                                                             |
| PHP                   | Scoped Pint and PHPStan                                       | Pint passed; PHPStan passed, errors: 0                                                                          |
| Format and whitespace | vp fmt --check and git diff --check                           | All matched files use the correct format; exit 0                                                                |
| Exact combined build  | Root build72732                                               | client and SSR exit 0; finance-DaTdXxBk.js                                                                      |
| Actual Chromium       | Synthetic PostgreSQL, EN 1440 light and FR 390 dark           | frozenActionsHidden: true; invalidActionsHidden: true; legacyActionsIntact: true; memberStatus: 403; errors: [] |

On both screens, a same-currency legacy invoice with a wrong-currency receipt made the exact Finance invoice subtotal and Overview amount unavailable. Restoring the fixture returned 10000000000000024.2309 XOF. No payment or reminder was initiated. The ordinary-member 403 comes from the separate read permission gate, not this delta.

## Screenshots

Evidence: workspace-resume-evidence/finance-issued-invoice-reader/pr112-review-correction/. Desktop and phone frozen, invalid, legacy actions, and wrong-currency subtotal screenshots.

## Self-review against the guide

Reviewed rows retain print and history. Legacy controls and translations are unchanged; some inherited Finance action labels remain in English under FR. No new wording or locale keys were needed.

## Data

No migrations or seeders changed. Actual fixture writes/restores touched only a disposable synthetic PostgreSQL database. Nothing was run on elcomware or elcomware_freshcheck.

## Speed

No new query, index, queue or cache. The display check uses the payment collection already loaded by the reader.

## Questions and gaps

This is deliberately a read/interaction correction, not a settlement or issuance policy. No routes or mutating handlers changed, and the existing reviewed issuance integration remains dormant.
