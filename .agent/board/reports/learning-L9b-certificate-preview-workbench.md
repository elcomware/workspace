# L9b — Actual issued certificate preview and record desk

## Scope

Replace the reference-only certificate list with an actual preview of the existing issued private document. Structure the client results and certificates views and staff completion desk around the approved compact record workbench and shared attached tabs. No new template authoring or course accreditation is implied.

## Implementation

- Use the existing authorised download surface for a same-origin `preview=1` request. The issued artifact is freshly checked against its private recorded size and digest. Only the exact JPEG contained in our own deterministic certificate PDF wrapper is accepted, with bounded length and expected image dimensions. No external PDF parser, regenerated certificate, duplicate file or public URL. Unsupported historical formats retain their PDF download; unavailable preview is explicit.
- Client record includes its actual owned grant ID to open the current transcript. Results and certificate views use the canonical connected `TabList`; both staff and client share the actual preview card. Staff can return to the learner register or cohort and existing issue/reissue/withdraw workflows remain unchanged. No extra authorization is granted by tabs or preview.
- Register the owner's compact record-heading/actions/tabs standard in `DESIGN.md`.

## Verification

Red unit regression: missing preview method. Green renderer 9 assertions, focused PostgreSQL 487 assertions including exact image, private no-store, foreign learner denial and corrupt artifact denial. Full PostgreSQL: 54 passed, 2,696 assertions; zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,514 assertions, 138 skipped. PHPStan, Pint, Vite+, types, SSR and module isolation pass.

Actual browser checked client results and certificate tabs, keyboard navigation, transcript link, staff certificate view, English desktop and French dark/phone. The returned JPEG was verified byte-for-byte inside the actual issued PDF. All displayed images loaded; no overflow or page errors. Seven private captures show working pages; they are not the raster designs. The final staff return link was rebuilt after those captures.

## Remaining

The richer all-assessment gradebook, unified cross-domain document register and full certificate register/studio layout remain separate visual/functional tasks. Do not manufacture competency results or template capabilities. No live deployment or data.
