# M4 · Page Builder and Sales route-owned styles

## What I did

Moved Page Builder and Sales styles to their owning route entries, retaining the five outline-row rules at their original global cascade position. Sales initial HTML explicitly prelinks its allowlisted static CSS. No business logic, records, routes, or authorization changes.

## Checks

- Red: expected Sales initial style test failure; green: 6 tests, 23 assertions. SSR build, TypeScript, VP formatting/lint, Pint and scoped PHPStan passed.
- Exact source `829ae03de8cb08ddf5b3bafa5dc9bdf21686fb0e`: [hosted CI 51320489148](https://github.com/elcomware/workspace/actions/runs/51320489148), every step successful.
- Actual baseline/candidate: 76 browser states, 1,168 element observations and 28 computed properties. Candidate hydrated views matched baseline except six transition color samples within 0.00044 alpha of the final background. The 68 remaining differences were previously unstyled proposal first-paint button properties; candidate initial styling now matches hydrated equivalents. Mobile tables render additional controls after hydration.
- Actual selected outline hover, device selection, preview and contact dialogs, Sales card hover, expand/collapse and list/board interactions. Twelve actual cross-route SPA visits via visible sidebar links across EN desktop and FR phone, without observed document overflow or page errors.

## Screenshots

Inspected 48 candidate screenshots: English/French, light/dark, 1440/390 widths. Existing public-home draft preview scaffold and untranslated builder chrome were identified during review, not introduced by this extraction. They are tracked separately. Drag-over and every proposal detail were not individually exercised in this slice.

## Self-review against the guide

Route owners retain their styles, no broad specificity override or duplicated route bundle. Same controls and authorization. Preserve current visual layout; first-paint proposal match improves.

## Data

Disposable synthetic fixtures, no production writes or migrations in this slice.

## Speed

Actual 500-row HTTPS PostgreSQL/Redis lab: 15/15 cold mobile visits, CLS 0 throughout. HTTP encoded bytes:

| Route    |     JS |   CSS | p75 LCP |
| -------- | -----: | ----: | ------: |
| Public   | 233661 | 85190 |   556ms |
| Delivery | 246366 | 96106 |   400ms |
| Sales    | 251518 | 94851 |   396ms |
| Finance  | 226079 | 98324 |   412ms |
| My Work  | 254093 | 92477 |   392ms |

All five tested routes pass the 250 KiB JavaScript and 100 KiB CSS targets. Staff routes other than Sales each reduce CSS by 12,946 bytes; Sales reduces by 6,519 bytes. These are local lab measurements, not actual-host latency.

## Questions and gaps

Final integrated exact release performance and screen checks, production-like real host/container gates and separate existing UI issues remain. Do not claim universal screen coverage or production readiness based on this bounded matrix.
