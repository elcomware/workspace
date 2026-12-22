# Finance and Payroll configuration wording

## What I did

Finance InvoiceTaxEstimate, Payroll EstimateDesk, shared FinancialConfigurationReview and the paired language catalogs.

## Checks

Scoped formatter, TypeScript and whitespace passed. Full combined production client build and actual Chromium review flow verify both modules.

## Screenshots

Requester in English at 1440 and assigned reviewer in French dark mode at 390, for Finance and Payroll. The fixture uses a training record and professionally named reference register; it was never seeded into production.

## Self-review against the guide

Help controls are beside their subject rather than in separate banners. Effective dates and version history stay visible. Examples appear only in the existing permitted development chooser. In operation, use the actual status from the approval response; do not infer review status from the source provenance. No production activation, legal assessment or estimate endpoint behavior changed by this copy slice.

## Data

No migration or rate/parameter defaults. The independent reviewer and issued test decisions belong to a disposable SQLite organization. No real invoice, voucher or payment changed.

## Speed

No routes or network calls added.

## Questions and gaps

Reviewed activation and saved estimate history use a separate implementation and require fiscal-year evidence; this wording change does not activate a policy.
