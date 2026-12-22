## What I did

Wired the Finance invoice register and its read-only print panel to use exact frozen display values when the backend has verified an issued invoice snapshot. The file format, labels, existing legacy displays and all draft, issue, edit and payment affordances are unchanged.

- The register uses the frozen strings for the total, balance and corresponding CSV cells. An unavailable reviewed value displays a dash and exports an empty cell instead of a guessed number. Amount sorting is not offered on pages with frozen or unavailable rows because the shared grid cannot correctly order mixed number and exact decimal values.
- The print panel uses the same read-only display adapter for gross, received and balance. Locale grouping and decimal punctuation use the existing exact decimal formatter; the real stored ISO code is retained.
- The renderer handles existing legacy invoices with the prior number-based display and CSV values. No route, backend mutation or official consumer is part of this client change.

## Checks

| Check                                            | Actual output                                                                                                                                                                                  |
| ------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Scoped VP format and lint; full TypeScript check | Passed.                                                                                                                                                                                        |
| Local exact formatter/CSV value check            | Passed EN/FR precision, missing-value suppression and unchanged legacy default.                                                                                                                |
| Exact combined build                             | Client asset `finance-B46_S-0E.js`.                                                                                                                                                            |
| Actual Chromium, isolated PostgreSQL and browser | EN and FR at 1440 × 960; all four low digits preserved on register rows and receipt in the print panel. No renderer errors or horizontal overflow; legacy 1,234 currency formatting unchanged. |
| Physical PDF                                     | Two A4 PDFs, 1 page each. Text checked with Poppler and rendered pages visually inspected; the exact gross, receipt and balance match the register/print panel.                                |

## Screenshots

See `register-en.png`, `register-fr.png`, and the two A4 PDFs/rendered print pages in the issued-invoice reader evidence folder. All values and customer details in these captures are fictional. The real browser's print action was observed, and its captured print document was rendered with actual Chromium print styles. No physical print or real invoice issuance occurred.

## Self-review against the guide

Read-only display only. No application writer, publishing route, new wording, translations or edited legacy payment/input values. The genuine high-magnitude fixture deliberately shows an unresolved integration issue: the existing Outstanding and ageing cards still use their compatibility numeric projection, so their synthetic balance can disagree with the exact frozen register row. This is evidence for the next consumer integration, not a new official balance. The unchanged print template still uses existing English labels and its inherited page background under French.

## Data

Only synthetic isolated PostgreSQL records. No owner data, accounting posting, document delivery or actual charge.

## Speed

No additional client network request or per-row calculation of tax or payments; the view only formats the backend's frozen decimal strings.

## Questions and gaps

Residual aggregate, client portal, exact issue and settlement integration must be finished before exposing reviewed invoice issuance. This is not a production invoice flow or tax filing.
