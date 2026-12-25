# G3 · Reviewed printable A4 letterhead

## What I did

- Added a second genuine, fixed printable HTML generation capability, `html-print-letterhead` / `letterhead-a4-v1`. Bounded organization, tagline, address, email, phone and HTTPS website only; no custom markup, network, logo upload, arbitrary style or body fields. Exact plain text escaped. Brand heading, small tagline directly below, precise A4 page and ruled bottom contact footer. Separate review approval config empty by default.
- Shared Documents template registry, private preparation/order scope and renderer dispatch now explicitly select the exact accepted capability/version and its reviewed fingerprint. Existing signature renderer bytes and historical HMAC domain/ordered inputs unchanged; test checks exact legacy digest. Legacy encrypted storage name retained, no migration or history rewrite. Both templates use G2 one-use reservation, asynchronous execution, final authority checks and expiry purge. Format remains private HTML, not server PDF.
- No new public route, seller approval, pricing, buyer data, product activation or live dispatch. Buyer presentation must choose the correct schema for exact capability; route/attachment owner separate.

## Checks

- Test first: missing letterhead classes failed expected.
- SQLite: 22 passed, 410 assertions (both exact renderers plus actual canonical accepted-order, encrypted-input, one-use and entitlement).
- PostgreSQL 17.12 synthetic UTF8: 22 passed, 410 assertions on G2/capture integration candidate; missing foreign-key indexes 0.
- Scoped PHPStan 0 errors, whole PHP Pint passed, module isolation 0 refs. Hosted exact gate pending.
- Both templates exercised successful exact current output, repeated reservation and worker, wrong buyer, changed/stale attempts, C5/local hold, expiry and input/output purge. Exact cross-template key/version and fields rejected; revoked explicit config quarantines input witness. No actual payment.

## Screenshots

Actual synthetic letterhead HTML rendered with official headless Chromium in print media: one A4 PDF proof, 594.96 × 841.92 pt, paper 793.69 × 1122.52 CSS px, footer ends at y=1073.39, 0 page errors and 0 network requests. Screenshot inspected; company and small tagline in compact header; document body intentionally blank stationery. Local browser printing is proof only, not a server PDF generation feature.

## Self-review against guide

Closed approved renderer dispatch, safe escaped plain text and finite limits, exact version pin, independent review and keyed digest, no executable input or public path. Existing signature preserved; no template category or arbitrary handler names. The same immutable history and single-use G2 lifecycle remain authoritative.

## Data

No migrations or owner data changes. Retained physical payload table name preserves history; exact reviewed template version and digest distinguish formats. Existing commands purge sensitive content and retain necessary minimal immutable history.

## Speed

Pure deterministic render outside authority transaction, bounded small output under existing 8 KiB cap, no remote assets, no added DB table or read loops. Current access stays selected and verified.

## Questions and gaps

Actual reviewed letterhead config and public product remain unavailable until approved. No uploaded logo or server PDF claim; future explicit rights-safe logo intake must be independently reviewed. Buyer portal capability-specific form and attachment presentation are separate. No activation or deployment.
