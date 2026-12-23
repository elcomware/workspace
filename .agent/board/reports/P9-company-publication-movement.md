# P9 — Comparable published B4W movement

## What I did

Added a manager-only, read-only comparison with the immediate immutable predecessor of the selected same-plan, same-year publication. No cross-year comparability or causal inference. Changed version, rules, attainment thresholds, anchor coverage, selected measurement windows or scalar coverage suppress movement rather than inventing comparable points. Complete known evidence is required; genuine zero remains zero.

The overall score displays both frozen five-point values. Normalized component points use the existing exact 100-point normalization. Leaf and sub-element changes are ranked by their signed weighted contribution to the corresponding pillar: Δ leaf × leaf weight × element weight / 10^12; Δ section × element weight / 10^6. The sum of all such leaf contributions is the pillar change, not the nonlinear geometric company score. Ranking uses exact rational magnitude and rounds only for display. At most three changed leaves and three changed sub-elements are displayed, together with actuals, baselines and targets. No source observation IDs, private narrative, or raw evidence metadata are exposed.

## Checks

- Red for missing service; red for raw rather than weighted ranking; green for asymmetric fixture (raw 100 × 10% = 10 vs raw 50 × 90% = 45; pillar delta 55). Zero, negative, coverage and malformed rule guards exercised.
- SQLite focused **5 tests / 124 assertions** including immutable predecessor, manager permission, prior history and preview, actual correction, one extra publication query only.
- PostgreSQL 17 **16 tests / 2437 assertions** including scorer, presentation, company publication and weighted movement regressions.
- Scoped PHPStan zero, Pint, TypeScript, Vite production build passed. Independent math, privacy and scope review, then independent weighted-change review approved.
- Authenticated browser on real PostgreSQL synthetic fixtures, EN 1440 desktop, FR 390 dark phone: a same-2025 revision changed purpose from 12.5 to 25/100; overall frozen B4W scores 2.50 to 3.15/5; purpose contribution +12.5 pillar points. First revision shows no prior; changed policy gives no movement; preview no comparison. No client error or overflow. Inspected and tightened four compact comparison cells, two by two on phone.

## Screenshots

Real application browser screenshots with synthetic scorecard and actual immutable publications; not production company results.

## Self-review against guide

No fresh source lookup on history, no new write or permission, no fabricated values, no causal or year-over-year claim. Exact geometric score stays unchanged; the view explains comparable revisions only.

## Data and speed

One additional scoped predecessor SQL query, bounded 300 indicators and three visible movers per category. No per-indicator query, no external call, no private evidence payload. Signed exact rational ranking, once-rounded presentation.

## Questions and gaps

Independent semantic mapping of different method versions or years, counterfactual causal explanation, and actual operational evidence/hosting acceptance remain separate. This slice does not certify the whole release.
