## What I did

Removed repetitive on-screen explanations from the management income statement, balance sheet, posted cash movements and bank statement comparison. Existing help tips now give short, professional scope guidance. The bank preview has a help tip and a concise accessible input hint. No figures, posted-entry scope, currency checks, unresolved/reversal warnings, actions or report formats changed.

## Checks

- Full TypeScript and SSR/client build passed (82872).
- Scoped Vite+ formatting/check on four components.
- Actual isolated PostgreSQL Chromium: each report at English 1440 and French dark 390, help tip keyboard focus and Escape, no viewport overflow or page errors, bank preview form available. No comparison balance submitted in this copy-only proof.
- Existing standalone print header context left intact, as required for a detached document.

## Screenshots

Actual captures: professional-report-{income,balance,cash-flow,bank}-{en-1440,fr-390}.png. Replay and output: professional-report-copy-qa.cjs and professional-report-copy-qa.log.

## Self-review against the guide

User-requested concise presentation uses the same help-tip component, controls and report structure. Actionable unsafe states remain visible. No synthetic values or claims added to application copy.

## Data

No schema, calculations, posted entries, configuration or user data changes. Synthetic isolated fixture only.

## Speed

No requests, queries or dependencies added.

## Questions and gaps

Hosted exact CI and independent review required.
