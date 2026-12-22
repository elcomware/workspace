# M3 · Public route coverage and metadata

## Actual route audit

A production SSR bundle of the integration test candidate, seeded isolated PostgreSQL and Chromium. All 30 fixed canonical page families in PublicSiteRoutes, two languages, two viewports 1440 and 390. Real page requests, blocked external destinations, no form submissions or real credentials.

- 120/120 HTTP 200 and 120 screenshots.
- Zero observed document horizontal overflow, loaded image failures, failed local requests or uncaught browser page errors.
- Preliminary unthrottled local browser LCP, 60 samples each viewport: desktop median 528ms, p75 564ms, max 976ms; phone median 520ms, p75 572ms, max 912ms. This is not mobile-network, concurrent-load or final production proof. The initial collector's raw sum of layout shift scores is NOT CLS session-window measurement; the durable collector now records both separately for future runs.
- Reviewed contact sheets of all first viewports, and individual problem areas. Shared cream/gold/black design and mobile rails render consistently, but the service planner has an unnecessary gap before catalog cards; public contact placeholder behavior, product visual pairing, CTA/offer journeys and deeper interactions need additional correction/verification. The route coverage is not visual or functional sign-off of every state.
- Evidence archive with all screenshots and preliminary JSONL was delivered privately in ChatGPT. Source repo remains free of large binary screenshots.

## Metadata defect and fix

The audit identified all four valid concept routes returning 200 while their titles said Page not found; 16 affected combinations across both languages and screen sizes. The app default suffix was Laravel rather than Elcomware Workspace in clean builds. Public titles had double-brand suffix behavior; many root routes shared the same generic description.

Give every fixed marketing route a purposeful, truthful language-specific title and description, retaining actual detail introductions. Keep the explicit public Elcomware title without the internal workspace suffix. Default workspace name now matches Elcomware Workspace instead of Laravel. This is not a claim of approved published client proof or new capabilities.

## Verification

- Actual baseline concepts 4/4 wrong-title assertion failed.
- After rebuild, 60/60 actual initial SSR routes in both languages have branded titles, no false 404/Laravel labels, distinct route titles and distinct meaningful descriptions. Durable regression scripts/agent/public-metadata.mjs.
- Actual mobile browser representative home, concept index, studio concept and pricing in both languages verified title ends with Elcomware and no Laravel/404 suffix.
- Production SSR build success. Exact whole-repository CI required; no new public URL or published record changes.

## Remaining

Publish-aware dynamic routes and sitemap, dedicated offer detail routes, coherent lead acquisition, consent/legal policy, per-page role/accessibility and dark-mode interactions, pricing whitespace, truthful product visual treatments and configuration-derived public contacts remain in the M3 plan. No live publication or staging activation.
