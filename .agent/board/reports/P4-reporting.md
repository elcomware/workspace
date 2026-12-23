# P4b · Unified strategic reporting

## What changed

- A request-local reporting snapshot shares selected objectives, indicators and the canonical evidence series across planning, Direction, quarterly views and suggested review agenda. Explicit goal threads use the same annual representative; unrelated same-name goals remain independent.
- Closed authoritative windows produce the same annual, quarterly and linked stakeholder actual. Missing evidence and mixed scalar/ratio totals remain unknown; open windows cannot erase completed results. Cross-quarter windows are not arbitrarily assigned to one quarter. Ratios aggregate raw numerator and denominator in exact decimal arithmetic.
- UI distinguishes source, coverage and open periods, never invents a recorder for an automated result, and disables conflicting manual recording. English/French KPI labels and concise help tips improve the real view. Configuration is still not exposed.

## Checks

- Focused SQLite and PostgreSQL 17: 15 tests / 177 assertions each; includes same-source Direction/Planning/agenda and no private narratives, bounded queries, ratio 54%, zero and unknown.
- Full local SQLite suite: 556 passed, 18 skipped, 10,913 assertions. PHPStan zero errors; Pint and Vite formatter/lint passed. Both client and SSR builds and TypeScript checked locally; exact hosted CI to follow.
- Actual Chromium walkthrough on isolated synthetic organisation: English desktop and French dark 390px, 54% prior closed reading persists with incomplete open window, manual save disabled, no horizontal page overflow and no browser errors.

## Remaining

Independent exact review and full hosted CI; source policy configuration workflow and scoped permissions, activation and further rollout. P5–P8 and M0–M6 remain open.
