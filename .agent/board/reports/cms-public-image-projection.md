# Public CMS image lifecycle

## Delivery

Published editorial covers and social images, menu icons and page-builder images now resolve the exact saved item, asset and version against current public website copies in one batch per projection. Only current, non-trashed, clean images in the approved publishable website library are eligible. The URL is reconstructed from the verified public-copy record; saved URLs and nonmatching references are not trusted. Withdrawn media no longer appears in public props, even before JavaScript. Draft authoring metadata remains unchanged. The public layout omits unavailable media frames and does not start a film player without a source; no unrelated image is invented.

## Verification

Original actual publish/withdraw regression failed because the saved cover and social image remained public props. Fixed real SQLite tests verify feed, menu, page builder, exact reference and other-tenant isolation. PHPStan 0, Pint, TypeScript and SSR build, full VP, module isolation 0, token TOTAL {}. Isolated PG publishing/editorial/builder suite 10 tests/390 assertions, FK indexes 0 before assertion-only isolation addition. Real synthetic PostgreSQL and Chromium: 16 article/builder cases, both languages, desktop JS-off and phone JS-on with actual SVG upload/publication and withdrawal. Image served HTTP 200 while published, then inaccessible (403/404) after withdrawal, URL absent from the visible pages and no blank article detail frame. Zero browser page errors; actual screenshots privately reviewed. Final targeted isolation 1/48; final whole SQLite 1047 passed, 24,356 assertions, 140 skipped.

## Data and scope

No new migration, dependency or production data. Used a synthetic geometric image and isolated test database; no real customer media was modified. Service promotional copy and independently configurable utility/rail controls are follow-up work, as are full Access permission and lifecycle workflows.
