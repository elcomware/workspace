# T14 · Media list usage batching

## What I did

- `Modules/Media/app/Queries/DocumentLibrary.php` batches usage only after the filtered table has selected its page. The same payload still exposes full authorized usage rows, the count, file paths through existing preview/download routes, versions, tags, and ordering. Candidate item IDs stay scoped to the owning organization of each authorized library.
- `Modules/Media/app/Queries/QueryMediaUsage.php` retrieves usage for the page in one SQL statement (zero for an empty page), using paired organization and item-ID constraints, and maps rows back by both IDs. Single-item usage and legal-hold/blocker behavior remain in place.
- `tests/Feature/Workspace/Media/MediaLibraryWorkflowTest.php` exercises the page and real JSON list API with 5 and 20 rows. Two authorized organizations each have a distinct source link; a third organization's document remains excluded. The existing upload, preview, download, share, and hold tests were run too.

Reviewed base: `bd82f48462500cb9318618a5fae12158a18ec2ee`. Verified original
blob hashes for both queries (d395f337/a8e624ca), both route owners
(b6cceac0/a35c28ed), and the regression file (badc8806) against the exact
commit. Local execution used an isolated source copy and existing built
frontend assets, not a full clean checkout of that commit.

## Checks

| Check                | Command/scope                                                                           | Final result                                                                                                             |
| -------------------- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Red, before batching | Scoped feature regression, SQLite                                                       | 5 rows queried usage 5 times; 20 queried 20 times; expected one each                                                     |
| SQLite behavior      | `pest tests/Feature/Workspace/Media --do-not-cache-result`                              | `{"result":"passed","tests":48,"passed":47,"assertions":734,"skipped":1}`                                                |
| PostgreSQL 17.12     | `pest tests/Feature/Workspace/Media/MediaLibraryWorkflowTest.php --do-not-cache-result` | `{"result":"passed","tests":3,"passed":3,"assertions":116}`                                                              |
| Static analysis      | `phpstan analyse` on both queries                                                       | `{"tool":"phpstan","result":"passed","errors":0}`                                                                        |
| Code style           | `pint --test` on both queries and the test                                              | `{"tool":"pint","result":"passed"}`                                                                                      |
| Actual browser       | Chromium 156, authenticated loopback app using PostgreSQL with synthetic file uploads   | `{"pageSizes":[5,20],"total":22,"pairedUsage":[701,702],"otherTenantAbsent":true,"legacyPreview200":true,"jsErrors":[]}` |

Whole-repository checks are not claimed. No TS/CSS/provider/schema changed.

## Screenshots

`workspace-resume-evidence/t14-media-usage-batched/index.html`: existing
Media List at 1440 px, after requesting 5 and 20 rows. Both synthetic
attachments still show “1 use.” The third organization's file is absent.
No visual change was made or proposed.

## Self-review against the guide

No design, language or screen pattern changes. The page and JSON list share
the same protected projection; the batch accepts only the already scoped page
IDs. No new module coupling.

## Data

No migrations or seeders changed. No owner database, external mail or live
storage access. PostgreSQL and SQLite fixtures contained synthetic data only.

## Speed

One `media_usage` lookup per nonempty list request rather than one per
displayed row, and zero for an empty page. The tested SQLite red result was
5→5 and 20→20 in the page; SQLite and PostgreSQL green confirm 5→1 and 20→1
both in the page response and JSON list API. This measures usage-query count,
not the total request count or wall-clock speed. No indexes, cache, or queue
changes.

## Questions and gaps

The number of usages (and versions) per item is unchanged and not capped by
this patch. Top-level renderers also still send legacy document/folder
props, and the list has grouped summary queries. Those are separate payload
candidates; do not silently cap details or remove props without confirming
all consumers.
