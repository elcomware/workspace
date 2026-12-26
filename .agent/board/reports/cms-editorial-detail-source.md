# CMS editorial detail source

## What I did

- Known service, work and journal detail pages now render the actual published title, description, body and browser metadata before JavaScript runs. Removed the post-render DOM rewrite for detail copy, related content and real Catalogue offers. Missing/unpublished records have no stale detail DOM. Existing detail layout and interactive offer opening preserved.
- Existing paragraph-and-bullet content keeps the established context/scope/handover layout. More expressive body content is parsed with the existing audited document-markup renderer. Related links and offer actions follow the published service association. Related labels use existing translations.

## Checks

- Full SQLite Pest: 1041 passed, 24070 assertions, 140 skipped (before final translation-only adjustment).
- Full VP and module/token gates passed, final TypeScript and SSR build passed. No PHP changes in this slice.
- Red actual no-JS browser test: the service showed the old bundled title instead of actual CMS publication. Final 36 actual PostgreSQL/Chromium cases passed: publish, republish rich markup, hide; service, case concept and article; English and French; JS-off desktop and JS-on phone. Verified heading, browser title, actual body, bold and link, absence on hide; no browser page errors.
- Exact hosted CI still required.

## Screenshots

Private storage/agent-review/cms-editorial-detail, 12 updated screens at desktop and phone. Inspected real test article desktop and service phone. Unassigned cover in synthetic fixture leaves existing media frame empty; actual public image projection/missing-cover treatment is next.

## Self-review against the guide

Preserved premium/chiseled layout and existing typography; synthetic publication only, no public edit or deployment.

## Data

No migrations or seeders, synthetic isolated PostgreSQL fixture only.

## Speed

Removed duplicate DOM rewrites and cloned offer rows; no new database reads.

## Questions and gaps

New locale-specific canonical routes, precise 404s and sitemap for unpublished records, public media safety/empty frames, home and about authored fallback/layout semantics still require follow-on work.
