# L05b · Symmetric locale homes and compatible cutover

## Scope

Owner-approved English and French canonical home addresses `/en/` and `/fr/` with slashless aliases, locale switch, authored home links, editor links, canonical/hreflang, sitemap and legacy routes. The original apex initially renders English with `/en/` canonical because the current interim site historically returned cacheable permanent redirects in the opposite direction. The optional temporary no-store apex redirect is not enabled by default. It must wait for a compatible cutover and rollback decision.

## Verification

- SQLite: 26 tests / 754 assertions, including both language aliases, canonical metadata, noindexed preview and optional query-preserving 302/no-store.
- Actual production browser/SSR asset build and TypeScript check passed. Final isolated PostgreSQL + SSR: 16/16 historical Astro paths resolved with reciprocal metadata, 78 unique canonical sitemap entries, and normal locale-switch round trips at 1180 and 390 px. Both English screenshots inspected in the preceding equivalent frontend build.
- Synthetic local browser transition exercise: warmed interim profile retained the apex when requesting the English locale, fresh profile reached the English locale directly, both displayed the compatible candidate and both rolled back successfully. This is not a live cache purge or proof that all real browser caches have expired.
- Hosted source CI [51384193303](https://github.com/elcomware/workspace/actions/runs/51384193303) successful at `5cd07f33d1a0bbb22793566fff1272678f218cd6`.

## Remaining

Keep `WORKSPACE_PUBLIC_APEX_REDIRECT` disabled at the first approved production switch, confirm rollback compatibility on the approved host, then consider enabling the reversible redirect. Initial apex compatibility avoids stranding returning visitors with the earlier cached redirect. No live site, DNS, workflow, lockfile or migration change.
