## What I did

Added two contextual actions to the existing Finance → Invoices workspace: Tax estimate settings and Estimate tax on a saved draft. Configuration uses a legal entity, named treatment, source citation, and effective dates, with an empty rate field where appropriate. A saved draft shows the latest independent estimate, exact currency/decimal amounts, provenance, and any stale warning. Missing configuration never appears as zero. Production disables estimation and hides synthetic configuration while still allowing unverified settings to be recorded.

The five affected paths are `InvoiceTaxEstimate.tsx`, `InvoiceRegister.tsx`, `InvoicesSection.tsx` inside `Modules/Finance/resources/js/Components/finance/`, `Modules/Finance/resources/js/Pages/finance/index.tsx`, and `Modules/Finance/resources/css/invoice-tax-estimate.css`. The root combined the EN/FR UI map with backend keys.

## Checks

- Whole-repository `npm run types:check`: exit 0; scoped VP lint/format and `git diff --check -- Modules/Finance/resources`: exit 0.
- Production bundle Chromium, synthetic development mode: no-setting state disabled recording, intentionally selected fictional source; actual generated estimate 100.1234 + 12.5154 = 112.6388 XOF. A second setting marked it stale without relabeling or replacing original values/source. Issued row had no estimate action.
- Actual French dark mobile at 390px: zero horizontal overflow and localized stale status. Production-mode browser/API: estimate state disabled and no snapshot or synthetic selector; setup still allows unverified records. Ordinary membership returned 403. No JS exceptions.
- Scratch SQLite readback: 2 appended synthetic policies and 1 snapshot. The official draft stayed draft, linked to no journal, at unit price 100.1234 and unchanged recorded tax_rate 0; journal row count 0.
- Backend PostgreSQL exact-money and permission tests are separately documented. No statutory/legal, owner deployment, or cross-browser proof claimed.

## Screenshots

- `tax-setup-1440.png`: settings, explicit fictional treatment and recorded source history.
- `tax-estimate-1440.png`: persisted fictional exact estimate on the saved draft.
- `tax-estimate-fr-dark-390.png`: French dark mode, stale snapshot and original source.
- `tax-production-disabled-1440.png`: estimate disabled as intended; unverified configuration only.
- Final actual compiled browser run after dialog isolation: 608px wide at x416, header inset 16px, correct light paper select and ink, no legacy form styling, console/browser exit 0. Visual screenshots inspected.

## Self-review against the guide

Used the existing invoice register and shared actions, status chips and exact money/date formatter. The tool is not in issued invoices, invoice editing/printing, receipts, or journal posting. Use private JSON scoped to the selected entity. Do not infer default rates or treat estimates as actual billing.

## Data

Only synthetic requester identities, client, entity, invoice and fictional tax policies in an isolated SQLite database. No mail or external traffic. No installed owner environment was accessed or altered.

## Speed

Only opens two small API reads when needed for a draft (one for settings); no extra invoice register requests, package or background subscription.

## Questions and gaps

No authoritative accountant approval, statutory tax treatment, filings, district-specific rules, invoice application, real rates, or production readiness claimed. The backend returns the latest 100 settings versions and the latest estimate on a draft; this interface does not supply bulk history, rate publication or rollback.
