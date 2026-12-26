# CMS Home, Story and public links

## What changed

Published homepage and story states come from the first public site and enabled language routes. A draft-only, disabled or withdrawn publication is not replaced with bundled copy; unavailable native pages are noindex and omitted from sitemap/alternates. Bootstrap compatibility remains for an unconfigured editorial kind. Published empty builder layouts stay empty. The real builder hero marker, headline, summary and primary action/link appear in the initial React render, including SSR. The story uses its published heading, summary, rich body and available image without a duplicate heading or empty photo frame. Sector work links now use current published work records and their localized paths; the final client-side editorial content mutation was removed.

CMS View live uses the authoritative published localized service/work/article route, independent of homepage publication; legacy /articles/ and /journal/ routes resolve to the canonical /insights/ address. Only matching published locale records can be linked. Private preview remains in-memory and noindex.

## Checks

Initial regression proved missing publication-state props. Tests cover English/French publish order, disabled locale, withdrawal and sitemap, story publication/hide, direct CMS links, alias normalization and translation coverage. Final targeted PostgreSQL 7 tests, 388 assertions; missing foreign-key indexes 0. PHPStan 0, Pint, TypeScript, SSR builds, full VP, module isolation 0 references, token TOTAL {}. Final exact whole SQLite 1045 passed, 24,282 assertions, 140 skipped.

Final actual synthetic PostgreSQL/Chromium 32 page checks: two languages, desktop JS-off and mobile JS-on, four phases (initial publication, real builder edit and story republish, explicit empty layout, withdrawal). Actual hero marker/headline/summary/action/href, story hero and allowed rich body verified, no client page errors. Screenshots privately reviewed. Synthetic setup lacks published film/media; empty source warnings remain for the separate public media projection work, not an invented image or claimed production check. No live deployment or data changes.

## Scope and next steps

No new migrations or changed dependencies. Public media coverage and withdrawal validation, configurable promotional copy and independent menu placements remain separate follow-up work. Entire CMS correction is not represented as complete here.
