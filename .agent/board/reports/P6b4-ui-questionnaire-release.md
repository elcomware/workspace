# P6b4 UI — Private questionnaire release

## What I did

Connect the moderated result release to the existing manager desk with explicit review confirmation and reason. Published and corrected results retain private, versioned audience constraints from P6b4. A reviewer assignment alone does not confer access; a link appears only when the current viewer passes the same published-result authorization. The result page shows scores, policy/revision and optional descriptive individual nine-box with accessible axis labels. Rounded presentation does not determine exact threshold classification. No automated personnel decision, no disclosure of reviewer answers, identifiers, digests or reasons.

## Checks

| Check                                     | Result                                                                                                                                                       |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Red before routes                         | expected 403, actual 405                                                                                                                                     |
| SQLite publication suite                  | 5 passed, 206 assertions                                                                                                                                     |
| PostgreSQL 17 publication suite           | 5 passed, 206 assertions (combined 8/365 with annual-rule checks)                                                                                            |
| PHPStan                                   | 0 errors                                                                                                                                                     |
| Scoped Pint, TypeScript, client/SSR build | passed                                                                                                                                                       |
| Chromium                                  | synthetic manager reviewed and explicitly issued, distinct staff account opened authorized result via assignment, French dark 390 no overflow or page errors |
| Hosted CI                                 | pending                                                                                                                                                      |

## Screenshots

Inspected manager publication (EN 1440) and separate staff recipient (FR dark 390). The compact score panel and descriptive nine-box place side-by-side on desktop and stack on phone. Fixed French matrix header wrapping and excessive full-width scores.

## Self-review against guide

Reused existing virtual forms, panel, help and navigation. No release from an unreconciled current account: the underlying exact launch identity and current role gates remain unchanged. Private page uses no-store and no-referrer; global encrypted Inertia history remains in place. POST requires JSON, explicit consent, current moderation and prior release, with independent locked recheck. Real employment and financial decisions are human.

## Data

No schema or seed modifications. Synthetic users and isolated local data only.

## Speed

One exact target read for assignment detail; no broad result list or raw question answers loaded in private release page.

## Questions and gaps

A recipient desk for leads with no questionnaire seat, version-bound acknowledgement, and explicit history navigation remain separate work. No real employee result issued.
