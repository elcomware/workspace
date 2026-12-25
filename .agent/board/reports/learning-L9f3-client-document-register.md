# L9f3 — Client document register and actual previews

## Scope

A single client-portal Documents register now provides legitimate project deliverables and issued invoices, own learner completion records, certificates and transcripts in one working list. It is not yet the final full purchase-document register.

## Implementation

- Aggregate independently owned bounded sources with exact chronological cursor, current project eligibility, kind dropdown and literal search. Encrypt the page token and bind it to the current viewer, filter and search. A selected row must come from the current authorized page. Reject malformed cursor input. A bounded proof-scanning source can return an explicit scan frontier, so a filtered candidate window cannot silently skip older eligible records.
- The actual private issued certificate image and the actual authorized printable transcript display in the selected document preview, with single, working Open/Download/Print actions where supported. The embedded transcript hides its standalone print control; the real print action opens its authorized print page. For a document without a renderer, actual metadata and existing access route remain, rather than a fake preview.
- Use the existing single ClientShell and document navigation. The actual browser initially exposed a duplicated staff shell because new client routes lacked an explicit shell mapping. Corrected both Documents and the standalone payment receipt mapping; staff portal pages remain in their intended shell. Compact filters, typed document icons, responsive selection and true cursor pagination.

## Verification

Red HTTP route 404 before implementation. Actual integration checks passed: mixed project/invoice list, selected kind and invalid cursor; separate source-scan boundary regression four assertions; own two certificates and another learner's empty result, embedded transcript without dead print button. Fresh PostgreSQL 58 tests, 3,163 assertions, zero missing FK indexes. Full SQLite 1,029 passed, 23,666 assertions, 138 skipped. PHPStan, Pint, Vite+, SSR, TypeScript, module boundaries passed.

Actual seeded PostgreSQL browser rendered 10 mixed document rows, genuine certificate JPEG and authorized transcript HTML, selected rows, search empty state and language/dark phone/desktop. Final screenshot re-run asserts exactly one client shell, real outer print action, no script-dependent print button inside preview, all images loaded, no overflow or page errors. Private screenshots remain outside GitHub. No actual charge, live data or deployment.

## Remaining

Accepted purchase and retained generated-document indexing, only-current verified receipt selection and access-term/privacy operational safeguards remain. Existing commerce routes stay available; this slice does not invent a receipt or claim full raster acceptance.
