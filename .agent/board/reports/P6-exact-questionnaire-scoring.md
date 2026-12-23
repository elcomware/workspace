# P6 · Exact questionnaire scoring foundation

## What I did

- Added the pure `WeightedReviewScoring` service. It consumes a frozen published definition, validated answers by reviewer role, and explicit human rubric selections.
- Score each question by its published choice, exact choice set/fallback, range direction, or human-selected rubric level. Qualitative evidence is never scored.
- Normalize the question, section and reviewer weights independently on the performance and development axes. Use exact rational arithmetic throughout and round only each returned display value to six decimal places, half up. Per-reviewer sections and questions show scored, excluded, unassessed or incomplete evidence without exposing answer content.
- Explicit N/A uses the published zero/exclude rule. Exclusion normalizes only the remaining weight at each level; an all-excluded axis has no score. Missing optional scored evidence, missing required evidence and an unresolved weighted rubric are not silently zeroed or excluded. Required evidence, including unscored qualitative evidence, must be present for the evidence-complete flag.

## Checks

Original builder test-first run failed on all three initial cases with the scoring class not found. After cloud recovery, all three source/test SHA-256 hashes matched the independently reviewed revision. Actual root retest on current merged base used PHP 8.4.29.

| Check                                                                                      | Real final output                                        |
| ------------------------------------------------------------------------------------------ | -------------------------------------------------------- |
| Focused Pest, SQLite and PostgreSQL 17 environments, including frozen model/validator path | `"result":"passed","tests":4,"passed":4,"assertions":22` |
| Whole repository PHPStan                                                                   | `"result":"passed","errors":0`                           |
| Pint scoped to service and both tests                                                      | `"result":"passed"`                                      |
| Repository module-boundary audit                                                           | `0 refs`                                                 |

## Screenshots

Not applicable: this slice has no UI or HTTP integration.

## Self-review against the guide

Uses the existing Brick Math dependency, immutable template rules and answer validator. Content, reviewer identity and organizational authorization remain the responsibility of the future protected caller. No templates, product terms, routes or user interfaces changed.

## Data

No migrations, DB access, persistence or employment/pay side effects. Tests use synthetic evidence and an in-memory version model. Database engine checks are not relevant to this pure calculation.

## Speed

Scores one supplied assignment set in memory, without queries. Published template size limits already bound the number of entries. No production latency claim.

## Questions and gaps

No grade bands were invented: published schema v1 does not contain them. The completion flag describes evidence, not authorization, moderation or permission to release. A fully excluded axis may have complete evidence but no score. Role provenance, N/A approval, moderation, grade bands, result snapshots, protected release and the browser lifecycle remain separate. Independent source review approved the exact recovered scorer and tests; hosted CI remains required for integration.
