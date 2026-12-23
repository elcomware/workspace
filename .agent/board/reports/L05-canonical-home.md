# L05 · Preserve the published public home URLs

## What I did

The public English homepage now has the established apex canonical, with ordinary legacy English aliases redirected permanently to `/` and query retained. The French home retains the `/fr/` canonical and accepts the existing slash/unslashed visits. Legacy editor previews remain renderable and noindexed. Homepage canonical/hreflang, sitemap, locale/home links, Page Builder native homepage preview and local audit scripts now agree.

## Checks

- Exact source `76a328d685f7bb73f9f4ed7e5a6083a4c981ba17`: [hosted CI 51376946113](https://github.com/elcomware/workspace/actions/runs/51376946113) completed with conclusion `success`.
- Red ordinary alias test: expected 301, previously got 200. Focused rerun 25 passed, 747 assertions. The Laravel test helper trims trailing slashes; both actual French URL forms are intentionally accepted and canonicalized rather than introducing a redirect loop. Scoped Pint/VP, TypeScript and production client/SSR build passed.
- Actual isolated PostgreSQL+SSR local HTTP: **16/16** previously committed Astro sitemap paths returned 200, exact local canonical, reciprocal EN/FR and x-default links, and exactly one matching sitemap location. Sitemap 78 locations in this seeded development fixture (including synthetic published records, not a production approved count). No `/en/` duplicate home location.
- Five normal alias checks: `/en`, `/en/`, `/en/?utm_source=launch` 301 with relative destination and query preserved; `/fr`, `/fr/` 200 with French slash canonical. Actual Chromium English-to-French-to-English home locale round trips 2/2 at 1180/390 widths, no JS errors. Local runner exit 0.

## Screenshots

The source change is canonical/navigation rather than a visual redesign. Actual desktop and phone browser journeys and SSR metadata were verified.

## Self-review against the guide

Shared locale navigation and existing content links retained. No broad route rewrite, no host or edge policy change. Preview remains noindex; ordinary published metadata remains configured-origin based.

## Data

No migrations or real publication. Temporary local PostgreSQL, synthetic seed, loopback SSR and array mail only.

## Speed

No new query or cache. Normal alias redirect occurs before loading editorial content. No broader performance claim.

## Questions and gaps

This is canonical compatibility with the previous 16-route Astro sitemap, not approval of every Laravel page or proof of host SSR. Review remaining public content and forms, configure actual production public SSR and staging noindex, and repeat exact host checks after Codex hands off the private environment. No DNS or live deployment changes.
