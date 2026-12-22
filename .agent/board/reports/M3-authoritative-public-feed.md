# M3.1a · Respect the authoritative published feed

## Scope

When no published records are returned from the real tenant feed, the public website was falling back to bundled prototype entries. An empty or retired catalogue must not present old offers or prices. This slice changes the feed hook, not authored editorial detail fallbacks, and keeps existing live CMS callouts authoritative.

## Changes

- `useEntries` returns the authoritative list or a stable empty array. Bundled editorial copy remains available only for explicitly authored fallbacks.
- Update the comment in the PageSection live-offer lookup.
- Add a repeatable EN/FR browser regression in `scripts/agent/public-empty-catalogue.mjs`. Run only against a disposable loopback site with SSR and a local Chromium. It exercises true hydration by waiting for the page's hydration marker.

## Evidence

- Baseline red: empty migrated SQLite site with no published records returned three bundled offer panels for each language (SSR and JavaScript-enabled views).
- Green: the same empty site returned zero offer panels and the localized contact action in both languages, SSR and actual hydration.
- Positive control: created a synthetic published offer in the isolated test database; EN/FR SSR and actual hydration both showed it.
- Retirement control: retired the synthetic offer, leaving the feed empty; all four views again showed zero panels and the localized contact action.
- Production SSR build, full frontend check and type check exited 0. Full SQLite Pest: 528 tests, 510 passed, 18 skipped, 10,050 assertions, 104.194 seconds. Exact PR CI remains required.
- No production data or real client information was used. No change to workflows, consent, finance or published database records outside the disposable fixture.

## Remaining M3 work

The static editorial page defaults, privacy/recruitment copy, missing assets, complete published routes and sitemap, per-page metadata, offer journeys and every-page visual acceptance remain separate planned slices. The unconfigured site's missing media can still cause empty image-source warnings; this regression does not certify media fallback or visual quality.
