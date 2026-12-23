# M4 · Bounded Delivery record finder

## What I did

The portfolio previously loaded an unbounded outside-page record graph even if nobody opened the finder. At 10,000 synthetic projects this added 687,157 decoded JSON bytes to the ordinary response, and 20-client p95 was 772.88 ms with OPcache enabled. Replace that eager graph with a scoped, deliberate search returning at most 25 choices. Keep existing project detail finder, links, accounting metrics, role checks and core table behavior. Use the existing keyboard-accessible combobox with opt-in debounced remote choices and explicit loading, error, zero-result and refine-search states. Search canonical and translated type labels, preserve original Unicode and literal wildcard characters, and never return record descriptions or other tenants' data. Correct the visible portfolio table headings and timeline copy in French.

## Checks

| Check                       | Real result                                                                                                                                                       |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Endpoint test-first         | Red: missing route returned 404 instead of expected 401.                                                                                                          |
| Focused SQLite Delivery     | 3 passed, 123 assertions.                                                                                                                                         |
| Focused PostgreSQL Delivery | 3 passed, 123 assertions.                                                                                                                                         |
| Scoped PHPStan              | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                 |
| Scoped Pint and VP          | Formatting applied; no warnings or lint errors in changed TSX.                                                                                                    |
| TypeScript                  | Project-wide `tsc --noEmit` exited 0 again after final translation follow-up.                                                                                     |
| Actual build                | `npm run build:ssr` exited 0.                                                                                                                                     |
| Chromium 156                | EN 1440 light and FR 390 dark: filter-excluded task, keyboard Enter and Escape/focus restoration, localized finder, page-width check and zero page errors passed. |

Whole repository CI remains required before acceptance. Exact candidate HTTP rerun completed as below. Independent source review approved the revised Unicode, localized label, tenant and deep-link behavior.

## Screenshots

Synthetic Chromium EN 1440 and FR 390 dark: filtered portfolio with live search, and opened task detail. The user-visible proof uses fake seed data only; no actual private client data.

## Self-review against the guide

Use existing shared controls, no new visual tokens or module imports. Retain compact layout, explicit labels and keyboard interaction. Record titles remain authored, not machine-translated. The old local detail search remains local. Mobile portfolio filter strip can scroll horizontally as before; no global redesign in this slice.

## Data

No migrations or seeders changed. Local temporarily seeded database only. Tenant tests include a real matching foreign decoy accessible in its own scope and inaccessible from the original organization.

## Speed

Exact pre-change source `c7c1b9c6fdd69dca9977a30cbb28fff36f3ebb26` and browser-equivalent warm translations, isolated PostgreSQL + Redis TLS, nginx/FPM with PHP OPcache enabled. At 10,000 synthetic projects, all 100 ordinary Delivery requests at concurrency 20 succeeded but p95 772.88 ms, 43 SQL and 700,130 decoded bytes. The unbounded outside-project prop was 687,157 bytes. The new candidate skips that graph altogether and only searches on request, with per-kind SQL limit, overall result limit and debounced/cancellable client reads. The independent old direct service compatibility API remains for its existing test, not the HTTP portfolio. Exact candidate `f4851cff04233988ade6c087a0b2015f02808c20` (assets manifest SHA256 `3f4b0e07cadab9e7d3dcc11820bb66af3ba5d079d0a48c9c60bb0aef9d4ad727`) at the same 10,000 rows: 300/300 timed requests passed; 1/5/20-client p95 97.298 / 111.370 / 313.664 ms versus 214.430 / 288.370 / 772.880 ms. SQL 43 → 38; 700,130 → 12,975 bytes at 20 clients (98.1% reduction). OPcache confirmed active throughout. The latency gate passes on this diagnostic; 30 SQL target still fails. No cache or index changes; graph reuse and other query work remain.

## Questions and gaps

The scoped search still executes database text matching; evaluate actual search latency and indexing at 10,000 rows. The ordinary portfolio query target, other workload budgets, cross-role workflows and staging runtime remain open.
