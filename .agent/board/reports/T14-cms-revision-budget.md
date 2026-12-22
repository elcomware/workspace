# T14 · Website CMS revision read budget

## What I did

- `Modules/Publishing/app/Queries/CmsScreenData.php` now selects a route's newest revision, highest published revision and at most eight earlier published snapshots in SQL before loading their content. The SQL still sees all scoped metadata to preserve the exact latest update timestamp. The query is restricted to the same organization and first website.
- `Modules/Publishing/app/Services/CmsEntries.php` retains the existing ordering, archived English/French pairing, dates, and payload. It accepts a full-history timestamp for the CMS projection. The public website's original full-history caller is unchanged.
- `Modules/Publishing/tests/Feature/CmsRevisionReadTest.php` proves archived drafts were never counted as previously published, a short French history remains short, language links and live/draft remain identical, and touching a filtered old revision changes only the update timestamp.

Based on the exact-main-7d83 source archive; the original CMS query and service blobs are `3ea05f74e07852205efb18a9f45b60975b6b62fa` and `1c02087789db2620ef4a0525954783f346cb53e2`. Browser used existing locally built client assets; no frontend source changed.

## Checks

| Check            | Scope                                                                                                    | Result                                                                                                                                         |
| ---------------- | -------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| Baseline red     | Synthetic SQLite history at 159 revisions                                                                | `Failed asserting that 159 is identical to 17.` Existing content assertions passed.                                                            |
| SQLite           | `pest Modules/Publishing/tests/Feature --do-not-cache-result`                                            | `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":227,"duration_ms":2415}`                                                   |
| PostgreSQL 17.12 | Same focused Publishing suite in isolated database                                                       | `{"tool":"pest","result":"passed","tests":6,"passed":6,"assertions":227,"duration_ms":3771}`                                                   |
| PHPStan          | Changed query and service                                                                                | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                              |
| Pint             | Changed backend sources and regression                                                                   | `{"tool":"pint","result":"passed"}`                                                                                                            |
| Chromium         | Open existing eight-version history, restore the oldest displayed archive into the local editor, no save | `{"visibleHistory":8,"oldestVisible":"en archived 80","oldestEnglishRestoredLocally":true,"sparseFrenchHistory":true,"writes":[],"errors":[]}` |

Whole-repository checks were not run for this isolated slice.

## Screenshots

`workspace-resume-evidence/t14-cms-revision-budget/index.html`: actual existing CMS history dialog section and the unsaved restored version at width 1440.

## Self-review against the guide

No visual, localization or authoring changes. The displayed window remains
eight paired archived publications. The page title, published preview,
timestamps, routes, and the existing authorization boundary are unchanged.

## Data

No migrations or seeders. Disposable synthetic PHP/SQLite/PostgreSQL and
Chromium fixtures only. No owner database, providers, publishing or mail.

## Speed

At 159 CMS versions, hydrated models dropped to 17: latest/live per recognized
locale route plus only the eligible archive window, and the one fixture version on
the additional locale route. No original version payload was changed. SQL still
reads narrow history metadata; no latency, cache, queue or index claim.

## Questions and gaps

This does not defer the register's documents by page or change full-history reads
in any other consumer. Published editor content and approval behavior are
outside this scoped read optimization.
