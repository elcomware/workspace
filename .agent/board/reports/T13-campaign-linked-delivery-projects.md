## What I did

Added the number of distinct Delivery projects linked to a campaign’s signed contracts. The count appears beside the existing signed result, separately from its value. No project title, identifier, client detail or revenue is shown.

## Checks

- Test-first confirmed the Marketing prop did not exist. Synthetic PostgreSQL passed 4 tests / 208 assertions and SQLite passed 4 / 207, including existing campaign result tests. Covered two projects on one contract, duplicate source rows, mismatched account and tenant, unsigned/future/lack of contract, true zero, absent providers, and no contract/portfolio query from unauthorized roles.
- Scoped Pint, PHPStan, TypeScript and client/SSR builds passed. The two locale entries are paired.
- Chromium English desktop/French phone evidence checks actual compact count and true zero without project names; an insufficient-capability Marketing reader sees the campaign but not that result.

## Screenshots

English 1440 and French 390 campaign screenshots in the isolated browser evidence folder.

## Self-review against the guide

Sales owns the typed signed-contract relation and Delivery owns the project aggregation. Marketing composes both through core contracts only, with organization-wide Marketing management, signed-result visibility and Delivery management required. Delivery matches organization, account and contract together and counts distinct project IDs server-side.

## Data

No tracking, payment, invoice, accounting, contracts, permissions or customer rows are changed at runtime by this read model. No project names or references appear in Marketing props. Missing provider or insufficient permissions returns null; an authoritative result with no linkage returns zero. Signed value was not changed.

## Speed

One grouped indexed equality join across the Sales relation and Delivery project source, without per-campaign queries or materializing identifiers in PHP.

## Questions and gaps

These are projects linked to signed contracts, not completed projects, cash receipts, attributable revenue, or a causal conversion claim.
