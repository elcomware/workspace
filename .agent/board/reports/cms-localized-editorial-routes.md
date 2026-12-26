# CMS localized editorial routes

## What I did

- New actual service, work and article publications now expose their stored locale-specific public paths. Published route lookup is tenant scoped, rejects ambiguous normalized aliases and reserved tool paths, and uses a bounded in-memory index (not one database query per link).
- Real CMS page targets link to the correct localized canonical URL. Legacy journal paths permanently redirect to the current insights route. New index and home journal links open actual published details, and the locale switch follows the translated path, not the same slug in another language. The published detail prop supplies its actual title, body and metadata.
- Configured website records without an actual publication return 404/noindex and disappear from the sitemap and alternates. Unconfigured bootstrap compatibility retained. Existing custom-page and Catalogue route behaviors preserved.

## Checks

- Red regression: new published article route returned 404 before this change.
- Full SQLite 1043 passed, 24115 assertions, 140 skipped. Isolated PostgreSQL 7 tests, 406 assertions; Missing foreign-key indexes: 0.
- PHPStan no errors, Pint passed, TypeScript, SSR build and full VP passed; module boundary 0 refs, token gate TOTAL {}.
- Actual synthetic PostgreSQL/Chromium: 12 browser cases across new service/work/article, English/French, desktop JS-off and phone JS-on. Verified index href, published detail, title, locale switch with distinct slug, canonical, no page errors. HTTP regression confirms alias 301, menu target, localized hreflang and sitemap, unpublished 404, ambiguous/reserved path rejection.
- Exact hosted CI still required.

## Screenshots

Private storage/agent-review/cms-dynamic-routes, 12 actual details. Synthetic fixture has no assigned media; separate media work will handle the empty frame rather than invent an image.

## Self-review against the guide

Existing layout and visual system retained. New work records do not inherit the old illustrative-concept disclaimer. Existing genuine UI labels translated. No new production claims.

## Data

No migrations, seeders or owner database edits. Synthetic test schemas only.

## Speed

No per-record database queries. Linear route index and collision checks, reuse feed in controller, existing bounded relational menu query.

## Questions and gaps

Home/about marketing content and publication withdrawal rules, public media presentation, separately configurable utility/rail shortcuts and the remaining approved Access work follow. No deployment.
