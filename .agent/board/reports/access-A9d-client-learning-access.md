# Access A9d — independent client learning access detail

## What I did

- Added `access.client_learning.view` as an independent resource permission, migrating existing concrete Access administrators without giving the permission to unrelated register readers.
- Added an optional Learning-owned contract and bounded tenant/client-scoped registration query, exposed only when the Learning module is present and the viewer has the separate capability. It distinguishes requested, rejected, active free access, suspended, revoked, expired, not started, unavailable and payment-dependent access. Paid access remains subject to the independent current payment check when entering a course.
- The attached Learning inspector shows course names, actual access/registration state and labelled dates. No marks, assessment answers, reasons, resource links, finance evidence or learner impersonation.

## Checks

- SQLite: 1,066 passed, 25,013 assertions, 140 skipped (1,206 total).
- PostgreSQL: 13 passed, 375 assertions, zero missing foreign-key indexes; real synthetic training seat remains payment-dependent.
- PHPStan zero errors; Pint, TypeScript, SSR and client builds; Vite+ 1,580 formatted/622 linted; 7,432 EN/FR keys, module imports 0, token check clean, staff navigation 9/9.
- Separate register-only reader cannot load the Learning inspector. Requested, approved, suspended, unverified and revoked states tested; foreign identity rejected. Two queries for a register page, no per-row reads.

## Screenshots

Real synthetic English desktop 1440px and French dark mobile 390px: three actual registrations, requested/suspended/active, translated state/date labels, no overflow or browser errors. Register-only reader has no tab and receives 403. Both views visually checked.

## Self-review against the guide

Reuses attached tabs, compact register, shared Panel, HelpTip, Button and locale formatter. The view is deliberately read-only; no grant mutation or finance authority implied.

## Data

One additive permission migration. No production changes, real email or payment.

## Speed

20 rows per page, one scoped joined page query plus count; no per-row settlement or learner content queries.

## Questions and gaps

Learning grant mutations require a separate authorized resource action preserving existing learning domain controls. Purchase entitlement panel, client security and invitations remain separate.
