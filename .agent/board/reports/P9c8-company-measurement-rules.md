# P9c8 — Company measurement rules

## What I did

Company B4W managers can create or revise annual measurement rules from the scorecard. Each pillar and element has independently weighted indicators, bilingual labels and domain/function attribution; exact integer parts per million require totals of 100%. Initial rules do not invent attainment thresholds. A revision preserves existing thresholds and each retained indicator's frozen definition unless the manager explicitly reviews its current definition. Existing published results remain unchanged. The reporting year list now includes annual plan years without prior rule versions.

The bounded picker disambiguates same-name indicators by objective title and stable indicator ID; stored readings retain objective and indicator IDs. Read and write throttles are independent so browsing does not exhaust the save allowance. It uses organization, strategic plan, year, annual anchor and pillar with a 25-row keyset. It supplies a digest of the exact live definition, never observed readings, notes or recording identities. The digest is a stale-definition check, not authentication. Existing manager authorization, locked version compare-and-swap, hierarchy, epoch and source checks still govern writes.

## Checks

| Check                                                                   | Result                                                                                                            |
| ----------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| PHPUnit/Pest SQLite HTTP, scoped finder, paging, frozen/repin rules     | 1 passed, 81 assertions                                                                                           |
| PostgreSQL 17 rules, previous company plans and five-point presentation | 3 passed, 159 assertions                                                                                          |
| PHPStan whole repository                                                | 0 errors                                                                                                          |
| Pint scoped                                                             | passed                                                                                                            |
| TypeScript and browser/SSR builds                                       | passed                                                                                                            |
| Browser synthetic manager                                               | EN 1440 first rules, save, preview, explicit target repin, saved revision; FR dark 390 no overflow or page errors |
| Hosted exact CI                                                         | pending                                                                                                           |

## Screenshots

Synthetic EN desktop and FR dark phone captures inspected. The phone field grid was tightened to one column for a readable French label; no production data or real score issued.

## Self-review against guide

Shared control and panel components, exact decimal-to-ppm entry, short help tips and both languages. Only authorized managers can view or change the definition. Prior definitions and issued scores are immutable. No default thresholds, indicators, weights or official measurement data.

## Data

No migration or seed changes. New rules and preserved definitions use existing append-only version tables. Revision conflict returns an error without replacing the draft. Synthetic browser and disposable SQLite/PostgreSQL only.

## Speed

Bounded anchor list, named units in one scoped query, candidate keyset capped at 26; no measurement data fetched by picker. Existing lock, index and epoch paths retained. Full route budget remains final release gate.

## Questions and gaps

Real business measurement policy remains configurable by authorized management; no live publication. Broader final staging and workspace verification remain in the release plan.
