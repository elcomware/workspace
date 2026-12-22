# P3 · Objective workbench

Role-scoped list and detail pages with private employee drafts, current independent reviewer controls, immutable goal and check-in versions, server-paginated search/history, and a scoped draft-creation selector. No authoritative strategic measurement is changed.

## Verification so far

- Focused SQLite actual 1 test / 122 assertions, including unauthorized draft publish and revise, shared employee team-parent disclosure, correction identity, paginated scope, bounded 25/500 query and payload, and protected routes.
- PostgreSQL isolated test before final privacy correction: 1/119. PHPStan passed before final correction; TypeScript with Wayfinder form variants, Vite client/SSR build passed.
- Actual synthetic browser on 1440 desktop and 390 phone: manager independently approved employee goal; employee saw validated definition, submitted check-in, no self-review control, phone no overflow. Creation picker opens. No actual customer data.
- Final exact PostgreSQL, independent re-review, browser creation/save and EN/FR dark/light walkthrough and hosted CI remain gates. Do not mark ready yet.

## Limits

Team membership uses actual Workspace memberships. Employees without accounts can have a unit goal; team summary evidence records the real recorder and independent validator. No fabricated accounts. Dates are checked at anchors, not continuous membership. File evidence and strategic indicator rollup remain separate.
