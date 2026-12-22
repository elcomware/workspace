# T14 · Page Builder revision read budget

## What I did

- The Page Builder's projection previously eager-loaded every revision and its blocks for every visible page route. In `Modules/Publishing/app/Queries/PageBuilderScreenData.php`, one organization-scoped SQL window projection now selects the newest revision and highest published revision per route before loading block bodies. Overlap is returned once.
- The same SQL projection retains the highest update timestamp from all revisions of every route, including a past or unsupported-locale revision. Before/after output structure, active revision, live revision, English/French block merge order and creation state are unchanged. Nothing about save, publish, public rendering or permissions changed.
- `Modules/Publishing/tests/Feature/PageBuilderRevisionReadTest.php` verifies the projection and counts actual hydrated versions and blocks at both history sizes, then checks that a historical edit updates the timestamp without changing the selected content.

Verified original builder query blob `71b54252ba469fc1a01c711c93f7e47be1c92442`, PageRoute model `9a6672151e6df5977cc837a248af54584406946a` and Publishing controller `20db3f0cc2fffcbfede23c4f35cff3d1b08a7ecc` at main `5a1c5123f1258977128d32de1769cbc4a29abcc6`. Ran on a disposable local copy overlaid with the exact builder query and existing frontend assets; not a claim of a complete exact checkout.

## Checks

| Check                     | Scope                                        | Real result                                                                                                                |
| ------------------------- | -------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Baseline red              | SQLite synthetic version growth              | Small: 5 versions + 5 blocks. Large: 215 + 215; expected same as small. Payload checks passed before the budget assertion. |
| SQLite green              | `pest Modules/Publishing/tests/Feature`      | `{"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":187}`                                                  |
| PostgreSQL 17.12 green    | `pest Modules/Publishing/tests/Feature`      | `{"tool":"pest","result":"passed","tests":5,"passed":5,"assertions":187,"duration_ms":3666}`                               |
| PHPStan                   | Changed query only                           | `{"tool":"phpstan","result":"passed","errors":0}`                                                                          |
| Pint                      | Changed query and test only                  | `{"tool":"pint","result":"passed"}`                                                                                        |
| Chromium 156 + PostgreSQL | Actual Page Builder and iframe Draft Preview | `{"renderedDraft":true,"liveControl":true,"bilingualDraftAndLive":true,"updatedIncludesHiddenLocale":true,"errors":[]}`    |

Whole-repository checks were not run in this isolated slice. PostgreSQL and browser
used synthetic records only. The browser confirmed that the live link remained
available; it did not publish a page or claim a live write.

## Screenshots

`workspace-resume-evidence/t14-publishing-builder-revision-budget/index.html`:
existing Page Builder and draft iframe with the correct current synthetic body
and 215 stored revisions, both at 1440 px.

## Self-review against the guide

No UI, geometry, language, authorization or shared modules changed. Inertia
payload equality was checked with both a small and large revision history.

## Data

No migrations, seeders, live media, queue changes or owner DB access. Only
a disposable loopback PostgreSQL database and in-memory SQLite fixture.

## Speed

At 215 stored revisions across three language routes, the Page Builder read
hydrated 5 revision models and 5 block models instead of 215 each. The 5-row
small fixture hydrates the same number. SQL still reads narrow revision
metadata from all eligible history to preserve the timestamp. No latency
or new index claims.

## Questions and gaps

Website CMS still builds its own history when the Pages route requests both
projections. This patch does not bound that separate history query or the
overall page count. CMS distinctly carries up to eight paired archived
publications and its own timestamp rules. A separate test should preserve
those before limiting CMS history hydration. Document Studio's saved records
already limit history per document, but its template chooser still fetches all
template revisions before retaining the newest per name. No changes there.
