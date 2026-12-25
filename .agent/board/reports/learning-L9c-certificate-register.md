# L9c — Dedicated certificate register and studio desk

## Scope

Implement a real staff Certificates destination with the approved three-pane layout: the certificate register and filters on the left, exact issued artifact in the centre, authoritative certificate record and recorded evidence on the right. The staff member can open the existing genuine issue/reissue/withdrawal and transcript workflows. The list is not a claim that every rendered certificate remains valid.

## Implementation

- The manager-only register derives the latest credential per recorded completion with one bounded 20-item list, escaped literal search and real state filters/pagination. Counts distinguish recorded, rendered, not issued, processing and withdrawn. No guessed eligibility, accreditation, template count or fake participant photos.
- Fresh certificate validity and artifact integrity are evaluated only for the selected tenant-scoped record. The list does not expose file paths, learner emails, private answers or moderation reasons. A foreign grant is not found; a learner cannot open the staff screen.
- Compact real summary cards have meaningful coloured icon tiles and one-row controls where the desktop permits. Shared actual-certificate preview and evidence components preserve the cream/chiseled style. Phone reflows rather than clipping content.

## Verification

The actual PostgreSQL path initially returned 404 before implementation; the focused regression passed 517 assertions after adding the register. A real 30-learner growth fixture completes and passes required assessments before recording completion. The register query count stays identical from one to 31 recorded completions with the same selected record; the second filtered page has ten actual unissued records. Tested permission denial, foreign organization grant, withdrawn current credential and empty filters.

Actual seeded browser at 1586×992 and 390×844 verifies real selection, empty search, real issued preview, English light and French dark, all images loaded, no overflow and no page errors. Separate private screenshots capture the result, not mockups. Global operations form defaults originally inflated the search row; compact scoped layout fixed it and was re-run. Fresh PostgreSQL: 54 passed, 2,726 assertions, zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,544 assertions, 138 skipped. PHPStan, Pint, types, SSR, Vite+ and module isolation passed.

## Remaining

New certificate template authoring and approved visual style for new issuance require their own immutable template version, without changing any issued certificate. The learner gradebook and unified document register still require dedicated work. No deployment or live data.
