# M3 · Dedicated public offer detail

## What I did

Published offers have their own EN/FR detail route rather than only an expanded service/planner card. The route uses the same authoritative published feed already requested by site chrome; only a case-exact route-safe alias with exactly one bound Catalogue record and published localized title resolves. The public page exposes authored title, summary, scope, inclusions and meaningful positive indicative price only. Drafts, hidden and ambiguous offers remain absent, without showing internal IDs. The planner links to the route; service cards keep their current inline detail and add the full-page link, including dynamically updated cards. The contact CTA carries service and offer selection.

## Checks

- Red: new detail route returned HTTP 404 instead of 200 before implementation.
- Targeted SQLite and isolated PostgreSQL: 5 tests, 125 assertions each; tenant, aliases, missing locale, hidden, draft, unbound and duplicate adapter rows, no repeat feed evaluation.
- Production web and SSR build completed; Pint, PHPStan, npm check and TypeScript passed locally. Exact PR Actions required.
- Actual loopback Chromium catalogue to offer to contact: 12/12 combinations (EN/FR, light/dark, 1440/1180/390). Canonical link, localized h1/title, viewport width, selected offer visibly displayed, intended service input and no uncaught page errors verified. No external requests or form submission.

## Screenshots

12 full-page PNGs and index.html gallery saved in private QA evidence. All reviewed in desktop/phone contact sheets; corrected scope columns occupying only half the desktop row and excessive vertical spacing, then reran. The shared rail remains fixed on mobile; the CTA is reachable by scroll and was clicked in each journey.

## Self-review against the guide

Reuse the site layout, shared type, brand tokens and glyphs. No hardcoded rates, third-party provider calls or fictional claims added; localized authored copy is preserved. No hidden price invented for zero/absent indicative amounts. Untranslated legacy offers intentionally return a real 404 in the missing language. Configuration-derived public contact placeholders are a separate identified M3 issue.

## Data

No migrations or seed changes; synthetic isolated test data only.

## Speed

Reuse the same feed on successful and missing offer routes, without an additional Catalogue read or per-offer query. No new cache or index. No staging load claim.

## Questions and gaps

Offer sitemap inclusion, dynamic verified source attribution, and end-to-end submitted brief reporting are separate follow-ups. Browser verified actual visible prefill, not submission or production conversion. No live publishing or deployment.
