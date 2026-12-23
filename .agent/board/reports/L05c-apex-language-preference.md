# L05c · Select visitor language at the apex

## Scope

The apex selects a signed-in member's supported saved language, otherwise the browser's preferred supported language, with English fallback. French preferences receive a temporary, non-cacheable redirect to `/fr/`, preserving the query. The first-launch English fallback renders at the apex with canonical `/en/` to remain compatible with the current interim site's previously cached reverse redirect. The existing opt-in flag can enable a reversible temporary English redirect after a rollback-compatible cutover. Both explicit language paths and noindexed previews remain available and are never overridden by browser preference.

## Verification

- Isolated SQLite red before negotiation, then 28 tests / 779 assertions passed. Weighted and regional locale preferences, unsupported fallback, signed-in saved preference, explicit locales, no-store, Vary and legacy previews verified. Scoped Pint passed.
- Actual isolated PostgreSQL SSR and Chromium normal navigation: French browser landed on `/fr/`; English and unsupported German browsers rendered the compatible English apex, canonical `/en/`. All three preserved the query and could explicitly navigate both language homes with correct language and no page errors.
- Hosted source CI [51399302060](https://github.com/elcomware/workspace/actions/runs/51399302060) successful at `01d09bce6de1d82ad901e7f6008731f317f0ec58`.

## Remaining

Confirm the actual approved host serves the right private/no-store negotiation response and rehearse the initial compatible cutover and rollback before enabling English apex redirects. No live site, DNS, workflow or lockfile change.
