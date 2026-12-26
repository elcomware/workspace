# L9i — Versioned certificate template studio

## Scope

A real staff certificate design workbench with selectable curated palettes, actual rendered example, immutable published versions and future-only issuance. This is not a general document-layout editor or an accreditation service.

## Implementation

- Add a tenant-scoped immutable published design record with version, display name, palette, publisher and time. A manager's expected version is checked under the same organization lock as credential issuance. Classic, teal, navy and plum are supported; nothing rewrites an existing published version.
- Future issue or reissue snapshots the exact design version into the credential. Existing issued PDF, evidence and verification do not change when a new design is published; retries on existing failed credentials retain their original snapshot. Default legacy design remains unchanged.
- The new renderer family uses brand-correct chiseled gold frame, coloured corner folds, a decorative rosette, prominent learner/course typography and existing authoritative QR verification where applicable. The classic renderer stays available and unchanged for historical documents.
- Template studio presents the actual current version, history, palette choices and independent EN/FR preview. The example is explicitly marked not a certificate, is not stored or issued, and has no verification URL. Staff-only private preview is rate limited; no new public personal data. The actual certificate register shows its frozen design only to staff.

## Verification

Red missing template route, then actual lifelong assessment/completion lifecycle test passed 599 assertions. It includes staff preview JPEG, publication/stale version rejection, learner denial, existing PDF checksum preserved, future reissue pinned to teal version 1, second future navy version 2 without changing the issued document, and idempotent issuance. Fresh PostgreSQL 62 tests, 3,480 assertions, zero missing FK indexes. Full SQLite 1,029 passed, 23,740 assertions, 138 skipped. PHPStan zero errors, TypeScript, SSR, format/lint, design-token dry run and module isolation passed.

Actual PostgreSQL browser migrated only a private scratch schema, selected a palette, viewed the actual renderer example, published a version, checked the preceding issued PDF's SHA-256 unchanged, issued a new actual v3 certificate through the normal staff dialog, and inspected the private rendered artifact. Refined visual dimensions, moved the studio URL under Certificates for correct navigation, rebuilt, and repeated the entire browser flow on a further synthetic eligible record. EN/FR desktop and dark phone passed, one shell, no overflow or browser errors. Private screenshots remain outside GitHub.

## Remaining

This studio intentionally offers supported palettes and display names, not arbitrary uploaded layout scripts or arbitrary claims. Full raster acceptance and branch synchronization are separate. No real certificate, live sale or deployment was issued.
