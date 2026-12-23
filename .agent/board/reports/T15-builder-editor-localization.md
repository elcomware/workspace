# T15 · Builder editing and shared control localization

## What I did

Localize Page Builder and Menu Builder chrome, static template metadata, field labels/help, validation, confirmation and keyboard labels, contact panel, shared tree and board expansion controls. Distinguish layout section position from HR job position. Leave saved labels, user-entered copy, canonical settings, URLs and data values untouched.

## Checks

- 213 paired additive EN/FR keys. Compared with exact prior main: all original 4,129 entries per locale preserve original values and order. Translation key tests red for missing new labels, green 4 tests/95 assertions. SSR build, TypeScript, VP formatting/lint and Pint pass.
- Actual browser EN1440 light, FR1440 dark and FR390 light/dark: 16 screenshot states including Page Settings, Menu, contact panel and Sales controls. Actual collapse/expand row counts match, Sales expand/collapse, language-dependent controls and authored synthetic text preserved, no page errors. Finance empty chart control labels verified; no populated chart expansion claim.
- Exact source `9593bb7f14e6813282ef005cef715873e8411000`: [hosted CI 51326359756](https://github.com/elcomware/workspace/actions/runs/51326359756), all steps successful.

## Screenshots

Inspected actual EN/FR desktop and phone layouts, including corrected French menu tree expansion labels and section positioning. Existing authored English content remains English when editing its English version; its language is not forced by the UI locale.

## Self-review against the guide

No changes to data or canonical values; existing routes and permissions unchanged. Localized static metadata distinct from authored names. Do not translate user-entered body or URLs.

## Data

Disposable synthetic app sessions, no publish or external writes.

## Speed

Combined local 500-row HTTPS PostgreSQL/Redis benchmark: 15/15 cold mobile visits, CLS0. Encoded JS/CSS in bytes: public 233668/85190, Delivery 246375/96106, Sales 251626/94851, Finance 226088/98324, My Work 254105/92477. All five meet 250 KiB JS and 100 KiB CSS; p75 LCP 332–444ms. Not a real production-host measurement.

## Questions and gaps

Full application-wide language/screen matrix, every template deep inspection, actual hosted runtime and cross-role workflow acceptance remain release gates.
