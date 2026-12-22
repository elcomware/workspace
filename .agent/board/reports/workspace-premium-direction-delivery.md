# Premium Direction and Delivery overview

The existing Strategy and selected-project Delivery overviews now prioritise actual decisions, risk and work queues over secondary reporting. Existing plan/project context, navigation, permissions and deep links remain. KPI counts and strategy progress are derived from the existing payloads; absent burn-up history is explicit. Local workspace icon accents and inset rows use the existing palette, no coloured vertical edge marker. Strategy watchlist shows a compact set with an accessible expand/collapse and the true count; all flagged items remain reachable. The actual progress percentage is shown directly, rather than a synthetic denominator. Delivery leaves an empty decision/risk queue honest.

## Evidence

Scoped format/lint and TypeScript passed; integrated client/SSR build completed exit 0. Integrated local Pest `{"tool":"pest","result":"passed","tests":291,"passed":290,"assertions":3856,"duration_ms":35001,"skipped":1}` includes the separately scoped running backend improvements. Exact hosted CI required for this branch.

Actual Chromium, disposable PostgreSQL: Strategy and Delivery at 1440, 1024, 390 and 320px, no viewport overflow, English plus French/dark phone smoke, zero page errors. Real Strategy decision entered by keyboard and opened its record; watchlist expansion revealed additional records and collapsed again; KPI SVG rings measured 44px and 39px rather than being mistakenly shrunk by the icon selector. A seeded synthetic Delivery risk displayed actual 4 × 3 score (12/25), opened its correct register record with Enter, and the existing Weekly report editor opened. No mutation or communications issued. Clean scratch media health and index audit zero. Actual screenshots retained privately.

## Boundaries

No migration, query, lock, workflow, new permission, artificial metric or external service changes. The existing lower panels and plan/project-level menus remain contextual; this is the overview polish only, not comprehensive coverage of every internal workspace screen. Remaining localized dynamic status descriptions, alternate plan fixture, weekly report save and complete/read-only project cases deserve separate coverage. Production readiness remains separate.

Independent review found an older pre-render four-KPI cap still limiting the expanded watchlist. Removed that cap; compact view remains two objectives/two KPIs while expansion includes every flagged item. Actual additional fixture created five flagged synthetic indicators in the disposable selected plan. The browser read the route's Inertia payload (13 flagged KPIs) and asserted every one appeared after expansion, including the fifth fixture. All 13 passed.
