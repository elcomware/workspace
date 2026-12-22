## What I did

Localized the Finance Invoices and Journals screen chrome. The invoice project filter, actions, register, receivable age groups, and the Project balances and Receipts tabs use concise French copy. The Journal list, table facets, actions, and split-pane names are localized as well.

## Checks

- All five original file blobs matched GitHub ref 7d83 before work.
- Scoped formatter, TypeScript, client and SSR builds passed. Added 61 paired keys with no conflict on that exact ref.
- Browser evidence records both English desktop and French phone checks, including canonical journal filter values and unchanged authored descriptions.

## Screenshots

English 1440 and French 390 for Invoices and Journals are captured in the browser evidence folder.

## Self-review against the guide

Only display text and accessible names changed. Journal facet labels translate the canonical server codes without changing the parameters sent to the server. Invoice status styling stays tied to its original canonical state, not to the translated label. The selected account identifier, tab state and all operation callbacks are unchanged.

## Data

No PHP, service, route, financial writer, policy or schema changes. No record was issued, paid, posted, exported or printed in verification. User-entered project, client, invoice and journal text is unchanged.

## Speed

Reuses existing translation hooks, controls and table facet presentation; no extra requests or dependencies.

## Questions and gaps

This is targeted screen chrome only. Complex journal-entry, invoice, payment and print dialogs are outside the slice.
