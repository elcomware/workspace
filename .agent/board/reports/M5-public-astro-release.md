# M5 · Owner-approved public-only Astro marketing release

## What I did

Versioned the public marketing release at `deploy/public-astro/`, including a curated patch against the original Astro prototype, isolated build script, exact optimized brand video and social-sharing cards, sitemap, manifest, Worker and live verification. The owner expressly approved the cutover on 23 December. The same existing Cloudflare Worker and custom domains remain in use, and the earlier holding version is available for rollback.

## Checks

- Actual isolated Astro build: `18 page(s) built`; 16 indexable bilingual pages plus English redirect source and 404. Initial preview had 32/32 desktop/mobile page checks. Clean rebuild of the release produced `Public-only site: 18 HTML pages, 62 assets.` and `exact asset hashes 62 / 62 same manifest True`.
- Local Worker syntax and six routing checks: `PASS local Worker six routing tests`. VP formatting and lint passed on the four changed lintable/formatable release files.
- Exact source `dbed84385c3637fe716de1f4a4c633a208866d02`: [hosted CI 51362097301](https://github.com/elcomware/workspace/actions/runs/51362097301), job `ci` success.
- Live HTTPS verification 27/27, including all 16 canonical pages, robots, sitemap, share images, optimized video, expected missing demo/unknown routes, and redirects. Separate POST contact returned 405. HTTP apex and HTTPS www redirect to the canonical HTTPS address. Actual browser English → French, theme, hero slide, service details and return to English were successful. Cloudflare API confirmed version 3 at 100% traffic, Free Website zone, three MX records unchanged.

## Screenshots

Actual preview and browser evidence were delivered to the owner. Original English desktop and French phone kept the prototype's visual design. Both 1200×627 branded share cards inspected and served live.

## Self-review against the guide

Static marketing content only. No mock office, API, sample vacancies, prices, unpublished downloads or private portal/workspace data. The site uses the verified company address and contact mailto. The prior notice remains a rollback version. No paid plan or new domain/email changes.

## Data

No migration, seeding, actual external mail or production app deployment. The owner explicitly approved only this static marketing cutover.

## Speed

Kept original 1440×810 nine-second brand video with smaller transfer size (2,598,756 → 1,110,092 bytes); visually reviewed equal-time frames. Two sharing cards optimized to JPEG. Final manifest has 62 paths, 61 unique assets totalling 6,846,700 bytes. No full Core Web Vitals or host performance claim.

## Questions and gaps

Keep the live apex unchanged while the owner has Claude prepare OCI. The Laravel app, private staging, portfolio, journal and download publishing scopes remain separately gated.
