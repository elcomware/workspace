# M3 · Published custom pages in the canonical sitemap

## What I did

Extend the existing canonical sitemap rather than invent new page URL formats. The Publishing contract exposes only eligible custom-page slugs and languages. The implementation applies the same first site, tenant, route aliases, order and locale rules as the public reader. An earlier unpublished/disabled match still masks a later alias; draft revisions never become indexed. WebsiteController uses PublicSiteSeo to create the existing canonical `/en/page/?slug=...` URL. Fixed public routes and missing-page behavior remain unchanged.

## Checks

| Check               | Actual output                                                                                                     |
| ------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Targeted before     | 2 regression failures: expected published URL missing                                                             |
| Targeted SQLite     | `tests:8, passed:8, assertions:324`                                                                               |
| Targeted PostgreSQL | `Driver: pgsql; database: elcomware_freshcheck; server: PostgreSQL 17.12` and `tests:8, passed:8, assertions:324` |
| Pint                | `{"tool":"pint","result":"passed"}`                                                                               |
| PHPStan             | `{"tool":"phpstan","result":"passed","errors":0}`                                                                 |

Full local Pest: `535 tests, 517 passed, 18 skipped, 10130 assertions`. First hosted run stopped on formatting of this Markdown report; corrected with the repository formatter, code unchanged.

Independent source review against main found no blocking correctness issue; actual second-tenant and second-site fixtures would strengthen coverage. Exact PR Actions required.

## Screenshots

No visible UI change. Real Laravel HTTP tests verify XML, canonical tags, enabled locale selection, publication, archive, draft masking and missing tenant.

## Self-review against the guide

No visual/control change. Module boundary maintained through the PublishedWebsite contract; controller does not query Publishing tables. Existing locale and URL policy preserved.

## Data

No migrations, seed changes, real data changes, or live publication. Tested SQLite and isolated PostgreSQL `elcomware_freshcheck` only.

## Speed

Reads only required route/locale metadata and correlated existence flags, not block bodies or page-version content. Lazy ID windows of 200 with eager locale loading; no per-route query. No new index or cache policy, no performance claim at production scale.

## Questions and gaps

Dedicated published offer routes, full public interaction and performance gates, and second site/actual second-tenant end-to-end fixtures remain distinct. No claim of release or staging readiness.
