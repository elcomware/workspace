# T14 · Publishing workspace query budget

## What I did

Publishing previously queried all four builders and a redundant, full history of sites, locales, menus, routes, versions, questionnaires and content blocks on every request. The server now selects one screen using the existing view values and falls back to CMS for unrecognised views. Pages retains both the page builder and CMS entries that the editor needs. Common organisation details and effective capabilities are unchanged. No new cache, permissions or migration. The React screen uses the returned view, preventing data and screen selection from disagreeing.

## Checks

Red regression: the default CMS response unexpectedly included pageBuilder. Green regression asserts the active props, absence of every inactive and redundant prop, common permissions and the fallback route. Four module tests passed, 174 assertions.

| Check                | Result                                          |
| -------------------- | ----------------------------------------------- |
| Pest parallel        | 274 passed; 3,543 assertions; 1 skipped         |
| TypeScript           | Passed                                          |
| npm check            | 535 formatted, 367 linted, zero warnings/errors |
| PHPStan              | Zero errors                                     |
| Pint                 | Passed                                          |
| Module isolation     | 0 refs                                          |
| Token audit          | TOTAL {} dry run                                |
| Build SSR and client | Passed                                          |

## Screenshots and browser

Fresh synthetic PostgreSQL and actual Chromium: all four sidebar destinations rendered at 1440, correct active navigation, mobile at 390 without horizontal viewport overflow, zero JS errors. CMS entry title changed in a draft, saved and verified after reload. Real Page builder, Menu builder and Locale builder rendered their existing seeded content; no seeded custom page, so the browser did not edit a custom page. Existing Page builder feature tests create, edit and reorder real drafts and verify menu locale tags. Eight desktop/mobile screenshots inspected. No layout redesign claimed.

## Self-review

Only active data is sent; Pages deliberately preserves CMS entries. Cross-screen links use full Inertia visits. Permissions and tenant predicates remain in existing query classes. Shared view state has no persistent cache. No new grant or removal of an active UI feature.

## Data

Disposable synthetic account and database only. No real modifications or public deployment.

## Speed

Measured actual authenticated PostgreSQL HTTP requests on the same seeded scratch data before and after. All HTTP 200.

| Screen         | Before | After |
| -------------- | -----: | ----: |
| Website CMS    |     64 |    20 |
| Page builder   |     64 |    26 |
| Menu builder   |     64 |    28 |
| Locale builder |     64 |    27 |

All four now meet the approximately 30-query target for this synthetic data. Counts are not a performance promise under production load.

## Questions and gaps

Broader T14 work remains: Dashboard/Strategy and other list budgets, list-specific indexes, lazy loading, queued work and cache invalidation. More extensive multilingual and live builder walkthroughs remain separate.
