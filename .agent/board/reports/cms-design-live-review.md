# CMS Design and Preview fidelity

## What I did

The native Home, Story and Article Design panels use the existing compact connected tabs, a real single-select visual layout, actual cover and SEO media, related service and publication controls. The independent Preview selector and device controls use the actual native website for Home and Story proofs and the existing Article proof for articles. Other CMS editors retain their fields and supported flows. View live now selects an enabled, directly published locale; native Home and Story use canonical routes, and native articles, offers and work use the public website's actual published-record overlay. Generic sites retain their own published paths. The CMS register restores its local selection/filter/paging context on return.

## Checks

- Targeted CMS canonical route and bounded revision Pest: 2 tests, 28 assertions, passed.
- Proof message unit checks: 2 passed.
- TypeScript, frontend check, client and SSR build, Pint, PHPStan and translation catalogue compilation passed locally; hosted CI verifies the exact committed tree.
- Full local parallel Pest was attempted but exceeded the scratch PHP 128 MB memory limit; no all-tests local pass is claimed.

## Screenshots

Fourteen actual browser screenshots and a matrix of English/French desktop light/dark and 390 px phone views are saved in the review evidence ZIP (Library: `libfile_fde3_f-92a5e9a23a948191b9f66b0e9f20fec7_af15f6f097d88191962835064756b0fe`). Zero page errors and no horizontal viewport overflow. The browser changed unsaved Home and Story titles, verified the private proof frame and their absence from the public feed, then switched to the original published view. The article's actual public record overlay, independent French preview and register return were exercised.

## Self-review against guide

Existing design-system tabs, colours and controls are reused. The shared angled TabList work is separate and integrates without duplicate CMS tab styling. No duplicate layout choices or publication actions. The mobile preview toolbar keeps real controls without horizontal overflow. Unknown or unavailable public links are not fabricated.

## Data

All browser checks use scratch synthetic seed data. No schema, lockfile, workflow, production or DNS changes. Unsaved native proof copy travels only in memory to the same-origin, token-matched preview frame, not a public URL or feed.

## Speed

Canonical identity resolves through the existing website locale mapping. Other generic site URLs are evaluated from bounded grouped data, not per-entry queries. The bounded revision query regression passes.

## Questions and gaps

Generic site Home/Story cannot display a private unpublished native proof and remain explicitly live-only. Native article proof is the existing local article presentation; its live link opens the corresponding published record in the actual public site, not an unrelated curated static copy. Native canonical pages require enabled, published locales for View live. No deployment is part of this change.
