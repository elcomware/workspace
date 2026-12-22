# P3 · Objective workbench

Role-scoped goal and check-in workbench with private employee drafts, current independent reviewer controls, immutable versions, server-paginated search/history, and scoped draft creation. No authoritative strategic measurement is changed.

## Verification

- Actual SQLite 1 test / 122 assertions; PostgreSQL 17 isolated 1/123; PHPStan 0 errors. Tests cover unauthorized draft publish and revise, shared employee team-parent disclosure, correction identity, paginated scope, bounded 25/500 query and payload, and protected routes.
- Independent exact source review approved 0464ab1; hosted tests run 51193413833 succeeded.
- Actual synthetic browser: manager independently approved an employee goal; employee saw validated definition and submitted check-in at 390, no self-review, no overflow. Employee then created a new goal with selected team parent through the rendered form, saved it, reopened it and switched to French dark mode at 390. Document width equalled viewport.
- Visual inspection revealed joined captions, weak input outlines, missing visible select labels and squeezed phone title. This follow-up corrects those using shared controls and exact localized number formatting. Rebuilt client and SSR, TypeScript and targeted formatting passed. Repeated actual draft creation, save/reopen, French dark phone (390 px viewport equals document width), and visually inspected corrected phone and desktop. Localized display is separate from canonical table search/sort/CSV values. Exact final hosted run and independent review are release gates.

## Limits

Team membership uses actual Workspace memberships. Employees without accounts can have a unit goal; team summary evidence records the real recorder and independent validator. No fabricated accounts. Dates are checked at anchors, not continuous membership. File evidence and strategic indicator rollup remain separate.
