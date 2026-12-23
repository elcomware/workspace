# P9c.7 · Five-point B4W achievement and noncompensatory attainment

## What I did

The three equally important pillars retain exact geometric aggregation on canonical 0–100 values; the score is presented on 0–5 via one exact half-up rounding. No missing evidence is assumed zero. An explicit annual policy defines four increasing lower bounds and freezes them in each version. An attainment level is ordinal and equals the weakest pillar's level, not the geometric score, so strong pillars cannot compensate for a weak pillar's classification. No implicit thresholds are used. Existing historical publications remain unchanged and unclassified if no policy was recorded.

- `B4wFivePointPresentation.php`, `B4wScorer.php`: exact rational arithmetic, cube comparison (no floating point or double rounding), positive strict threshold boundaries, separate display score and level.
- Company rule/capture services, version model and additive migration: canonical policy stored with each immutable version and capture; subsequent revisions must explicitly retain or revise it. Publication snapshots preserve the chosen policy and results. Legacy calls remain unclassified.
- Scorecard view and React: explicit /5 current/published headline and pillar scores, weakest-pillar level, help and expandable thresholds; element scores and attribution points remain on 0–100 explicitly. English/French exact values use locale formatting.
- `B4wFivePointPresentationTest.php`, `B4wFivePointPublicationTest.php`: mathematical invariants, exact threshold neighbours, missing versus zero, historical preservation, invalid policy rejection, legacy compatibility and browser allowlist.

### Statistical reasoning

Geometric mean is the equal-weight homogeneous score for complementary pillars. Harmonic mean is more imbalance sensitive but still compensatory; minimum-only would ignore improvements in stronger pillars. A separate weakest-pillar classification is transparent and noncompensatory. An exploratory 132,651-combination deterministic grid (0–5 in tenths) found zero violations of symmetry, bounds, rescaling, monotonicity or harmonic ≤ geometric ≤ arithmetic. Of these, 17,415 had geometric at least 3 while a pillar was below 3; illustrative, not a prescribed threshold. A 216-combination exact rational test verifies the inequalities and decision invariants under repository code. On 5/5/2, arithmetic = 4, geometric ≈ 3.68, harmonic ≈ 3.33. No specific threshold is represented as statistically or ethically inevitable.

Sources: [UNDP HDI technical guidance](https://hdr.undp.org/publication/citation-export/3356), [OECD/JRC Composite Indicators Handbook](https://www.oecd.org/content/dam/oecd/en/publications/reports/2008/08/handbook-on-constructing-composite-indicators-methodology-and-user-guide_g1gh9301/9789264043466-en.pdf), [Atkinson (1970)](<https://doi.org/10.1016/0022-0531(70)90039-6>). The company attainment policy is our design choice, not a claim that those institutions mandate it.

## Checks

| Check                          | Command                                                                                                                                                              | Real final output                                                           |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| Initial red tests              | targeted Pest before implementation                                                                                                                                  | missing class; absent result key; invalid policy accepted                   |
| SQLite                         | `php vendor/bin/pest tests/Feature/B4wFivePointPublicationTest.php tests/Unit/Strategy/B4wFivePointPresentationTest.php tests/Feature/B4wCompanyPublicationTest.php` | `"result":"passed","tests":7,"passed":7,"assertions":2304`                  |
| PostgreSQL 17                  | same tests against disposable PostgreSQL                                                                                                                             | `"result":"passed","tests":7,"passed":7,"assertions":2304`                  |
| Frontend                       | `npm run check`                                                                                                                                                      | All 879 files correctly formatted; 441 files linted without warnings/errors |
| TypeScript                     | `npm run types:check`                                                                                                                                                | exit 0                                                                      |
| SSR                            | `npm run build:ssr`                                                                                                                                                  | exit 0                                                                      |
| PHPStan                        | `php vendor/bin/phpstan analyse --memory-limit=2G --no-progress`                                                                                                     | `"result":"passed","errors":0`                                              |
| Pint                           | `php vendor/bin/pint --test`                                                                                                                                         | `"result":"passed"`                                                         |
| Module boundaries              | `php scripts/agent/xmod.php`                                                                                                                                         | `0 refs`                                                                    |
| Token gate                     | no new CSS                                                                                                                                                           | no CSS changed                                                              |
| Full hosted CI / fresh install | exact PR run                                                                                                                                                         | pending                                                                     |
| Media/index audit              | release gate                                                                                                                                                         | not repeated in this slice                                                  |

## Screenshots

Actual local Chromium on disposable synthetic database: English 1440 displays published 2.50/5, level 1, Purpose 0.63/5. Current preview 3.97/5, level 3, Purpose 2.50/5. French dark mobile 390 verified with no overflow or console errors. Attribution switch and indicator detail work; published result remains fixed. Screens inspected and delivered privately. Remaining viewport/theme matrix goes into final release gallery.

## Self-review against the guide

Existing shared controls and semantic coloured cards, short help tips, cream/dark palette; no invented policy thresholds or explanatory text in every row. Source evidence remains user-authored. Full visual and configuration editor gates remain open.

## Data

Additive nullable JSON column on immutable company rules versions. No backfill, no seed changes, no owner's data touched. PostgreSQL and SQLite synthetic publications verified, including a policy-only revision with unchanged geometric score and changed ordinal classification; old snapshots unchanged. Legacy unclassified history stays /100. Database downgrade requires backup; not done on real records.

## Speed

No additional query per pillar; policy is read with the current immutable version, scoring stays bounded. No queue, cache or index change. Final page timing/query budget gate remains.

## Questions and gaps

The annual policy editor and exact evidence review-token publication workflow are separate pending items. Numeric thresholds are company-configurable, not assumed. No production readiness or HR/pay/dividend decision inferred from the score.
