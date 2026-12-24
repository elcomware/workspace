# R2f · Public interior page translations

## Delivered

- Converted 123 inline bilingual calls (120 unique interface keys) in the public interior
  component to shared translations. 90 new entries per language, 272 public-only keys.
- Reused equivalent canonical French labels. Added context-specific book publishing and getting
  started labels to avoid reusing unrelated staff terms. Existing editorial and CMS data remain
  intact. Methodology wording is separate R3 work.

## Verified

- Red: new product label and source coverage failed; green: both route-owned dictionaries
  contain all 120 UI keys. Catalogue generator check, 21 focused tests / 375 assertions,
  full frontend check, TypeScript, client/SSR builds and scoped Pint passed. Initial fresh
  type check required normal Wayfinder generation; reran successfully.
- Actual native PHP, supervised SSR and Chromium on a newly migrated empty synthetic SQLite
  database: ten English/French service, work, products, privacy and service detail routes,
  HTTP 200 with matching SSR and DOM labels, 390px width with no horizontal overflow,
  zero page errors. The service-detail handover label exists in SSR and DOM; the French
  section was hidden by the existing page behavior in the test, so visible acceptance is
  deferred to the detailed screen review. Screenshots of French mobile products inspected.
- Raw public dictionary 18,895 bytes EN, 20,490 bytes FR. Not a latency measurement.
- Tested without external requests, production records or live content.

## Remaining

Other public component and tool translations, public copy, editorial and media audit. Do not
claim complete visual or production readiness from this source refactor. No workflow, lockfile,
migration, deployment or live data changes.
