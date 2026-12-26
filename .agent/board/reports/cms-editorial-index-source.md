# CMS editorial index source

## What I did

- Service, work and journal indexes now render the actual published entries from the initial React/SSR tree. Removed the post-render DOM clone-and-patch implementation for these indexes. Existing public layouts, localized links, category/search controls and photos retained. New records retain the existing homepage detail link until the localized detail-route slice.
- Public editorial feed now excludes disabled locale routes. Branded homepage layout also respects disabled locale; English fallback sections do not borrow from disabled English. Existing direct custom-page noindex contract remains unchanged.

## Checks

- Full SQLite Pest: 1041 passed, 24070 assertions, 140 skipped.
- Isolated PostgreSQL: 10 tests, 548 assertions; Missing foreign-key indexes: 0.
- PHPStan no errors; Pint, Vite Plus, TypeScript, SSR build passed. Module boundary 0 refs, tokens TOTAL {}.
- Red browser proof: original no-JS service index did not show the actual CMS publication. After change, 36 real browser cases passed: publish, republish, hide; three indexes; English and French; JS-off desktop and JS-on phone. Exactly one authorized test record on each index, then zero after hide. No browser page errors.
- Exact hosted CI required before merge.

## Screenshots

Private storage/agent-review/cms-editorial-index, 12 actual updated screens. Synthetic records did not contain licensed/assigned covers; empty media frames are fixture content, not a fake published photograph. Published image selection should be tested with actual library assets in the subsequent media/detail slice.

## Self-review against the guide

Preserves existing chiseled design, typography, layout and interface translations. No mock data in production or added static editorial text.

## Data

No migrations or seeders changed. Isolated synthetic PostgreSQL schema only. Owner database untouched.

## Speed

Existing bounded feed query, no per-row requests. Removed client-side list cloning and stale content replacement.

## Questions and gaps

Remaining editorial detail SSR/metadata, canonical links for new entries, home and about authored fallback/layout semantics, independent localized content and public media projection require follow-on work. No live deployment.
