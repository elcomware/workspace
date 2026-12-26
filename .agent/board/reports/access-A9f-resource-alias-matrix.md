# Access A9f — resource aliases and dynamic role matrix

## What I did

- Registered missing resource-local manage and wildcard choices for client accounts, project access, learning access and staff security. Existing concrete permissions retain their semantics; manage means only normal registered operations (view here), wildcard is explicitly full resource authority. Migration inserts definitions only, no grants or assignment scope changes.
- The actual role matrix had a fixed CRUD-like column list that concealed registered suspend, resume, reactivate and password reset operations. Derive columns from real backend resources; label known operations and keep unknown future operations visible. Added sticky resource labels so names remain readable when horizontally scrolling desktop and mobile.
- Localized role labels and explicit alias descriptions.

## Checks

- SQLite exact final suite: 1,068 passed, 25,069 assertions, 140 skipped (1,208 total).
- PostgreSQL focused: 6 passed, 131 assertions, no missing foreign-key indexes.
- PHPStan zero errors, Pint, TypeScript, SSR/client build, Vite+ 1,584 formatted/624 linted, 7,454 EN/FR keys, module refs 0, token check clean; 10 Node tests (9 navigation + dynamic resource columns).
- TDD proved absent aliases before migration/definitions; then all eight present, none automatically granted, view-only manage does not allow destructive actions, explicit wildcard stays resource-local, delegated wildcard requires correct authority, idempotent migration does not create role grants.
- Real browser editor issued a synthetic learning manage alias, then reader could see the Learning inspector but not change course access; restored original synthetic role.

## Screenshots

Actual English desktop and French dark phone: all eight explicit alias choices and lifecycle operation cells reachable; sticky resource names remain visible when scrolling to wildcard. No document overflow or browser errors. Actual review confirmation inspected.

## Self-review against the guide

Role permissions remain server-authoritative. Matrix now follows registered resource actions, shared style and compact labels; no new automatic grants. The editor still requires exact reviewed changes and reason.

## Data

One additive permission-definition migration. No live accounts changed.

## Speed

No additional role directory queries; operation columns are derived from existing response. The matrix scrolls internally rather than widening the page.

## Questions and gaps

Remaining purchase rights, client invitations/account security and route family audit are separate follow-ups.
