# M3 · Public-facing copy and career SSR

## Scope

Replace visible prototype instructions with truthful production-oriented content in the privacy information, recruitment descriptions and handover planner. The design studies remain explicitly illustrative (not fabricated client outcomes). The privacy page describes the observed enquiry and download mechanics only; it is not a complete or legally approved privacy/consent policy.

## Evidence

- Baseline browser regression on seeded isolated PostgreSQL: EN/FR privacy page showed prototype instructions; test failed in JS-enabled and no-JS views.
- On the first copy fix the career no-JS regression exposed a real SSR exception, `ReferenceError: location is not defined`, in OpenRoles' initial query handling. Resolve the selected vacancy from Inertia's requested URL so initial server rendering and hydration agree; browser popstate still uses the browser URL.
- Final EN/FR SSR and JavaScript-enabled views passed privacy information, truthful careers SEO description, missing-vacancy deep link and Work concept heading.
- Actual hydrated career interaction clicked "All open positions" from a missing job and removed the query, restoring the list. No application was submitted, no real provider contacted.
- Durable browser regression: `scripts/agent/public-copy-ssr.mjs`; loopback-only synthetic site with SSR and local Chromium.
- Production SSR build, full frontend lint/format and types checks passed. Whole local SQLite suite 529 tests, 511 passed, 18 expected skips, 10,062 assertions. Exact PR CI required.

## Remaining

Owner-approved privacy and consent policy, publication-state route coverage, dynamic sitemap, dedicated offers and conversion journeys, missing media behavior, full visual and accessibility review across public routes remain distinct M3 goals. Do not infer client results, careers acceptance or production readiness from this copy pass.
