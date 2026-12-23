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
| TypeScript                  | Project-wide `tsc --noEmit` exited 0 before final translation-only follow-up.                                                                                     |
| Actual build                | `npm run build:ssr` exited 0.                                                                                                                                     |
| Chromium 156                | EN 1440 light and FR 390 dark: filter-excluded task, keyboard Enter and Escape/focus restoration, localized finder, page-width check and zero page errors passed. |

Whole repository CI and exact candidate HTTP reruns remain required before acceptance. Independent source review approved the revised Unicode, localized label, tenant and deep-link behavior.

## Screenshots

Synthetic Chromium EN 1440 and FR 390 dark: filtered portfolio with live search, and opened task detail. The user-visible proof uses fake seed data only; no actual private client data.

## Self-review against the guide

Use existing shared controls, no new visual tokens or module imports. Retain compact layout, explicit labels and keyboard interaction. Record titles remain authored, not machine-translated. The old local detail search remains local. Mobile portfolio filter strip can scroll horizontally as before; no global redesign in this slice.

## Data

No migrations or seeders changed. Local temporarily seeded database only. Tenant tests include a real matching foreign decoy accessible in its own scope and inaccessible from the original organization.

## Speed

Exact pre-change source `c7c1b9c6fdd69dca9977a30cbb28fff36f3ebb26` and browser-equivalent warm translations, isolated PostgreSQL + Redis TLS, nginx/FPM with PHP OPcache enabled. At 10,000 synthetic projects, all 100 ordinary Delivery requests at concurrency 20 succeeded but p95 772.88 ms, 43 SQL and 700,130 decoded bytes. The unbounded outside-project prop was 687,157 bytes. The new candidate skips that graph altogether and only searches on request, with per-kind SQL limit, overall result limit and debounced/cancellable client reads. The independent old direct service compatibility API remains for its existing test, not the HTTP portfolio. No cache or index changes; measure actual new candidate payload/SQL at equivalent 25/500/10000 scale, then pursue graph reuse and remaining SQL budget. Do not claim the target met from code alone.

## Questions and gaps

The scoped search still executes database text matching; evaluate actual search latency and indexing at 10,000 rows. The ordinary portfolio query target, other workload budgets, cross-role workflows and staging runtime remain open.
