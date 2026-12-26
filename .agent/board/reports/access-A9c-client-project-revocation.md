# Access A9c — independent client project revocation

## What I did

- Registered `access.client_projects.revoke` separately from the client register and project-view permissions; all three are required for the mutation. Existing concrete full access administrators keep their intended grant.
- Added a scoped action using the current actor, organization, target client and exact project grant; it requires a reason and verifies current eligibility within the transaction. It delegates project grant revocation to the existing Portal action, preserving the audit record and not changing unrelated orders, courses or projects.
- Added a compact confirmation dialog using the shared chiseled modal, with the client and exact project displayed and a mandatory reason. Only authorized operators see the action on available grants.

## Checks

- SQLite: 1,065 passed, 24,934 assertions, 140 skipped (1,205 total).
- PostgreSQL focused: 6 passed, 775 assertions; zero missing foreign-key indexes. A scratch database originally used SQL_ASCII; recreated the scratch database with UTF-8, then repeated the checks.
- PHPStan zero errors; Pint, TypeScript, client/SSR builds, Vite+ 1,578 formatted/622 linted, 7,427 matching EN/FR keys, module boundaries, design tokens and nine staff navigation tests passed.
- Wrong client, unauthorized operator, missing reason and repeated revocation denied. The integrated synthetic buyer test retained its download and course access after project access ended.

## Screenshots

Actual Chromium 1440px English desktop: revoked the selected synthetic project; another remained accessible; checked the two client routes (403 / 200). French dark 390px: verified localized compact dialog, required reason, cancel preserving access, and no horizontal overflow. No browser errors. Screenshots inspected.

## Self-review against the guide

Uses the shared modal, buttons, attached tabs, common controls and locale catalogue. The action is project-specific, not an account-wide suspension. No real email, checkout or customer access.

## Data

One additive permission migration and audit reason support. Synthetic scratch databases only; no production deployment or owner-data changes.

## Speed

Reuses the existing project eligibility and scoped mutation; no background provider calls or new account-wide queries.

## Questions and gaps

Client invitation management, digital and learning entitlement panels, independent account security, and remaining route families are separate follow-ups.
