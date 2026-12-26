# Access A10a — independent client invitation register

## What I did

- Added dedicated Client invitations under Access, independently gated by `access.client_invitations.view`, with view-only manage/wildcard definitions. Existing concrete Access administrators retain view; no automatic alias grants.
- Added compact four-state summary, searchable paginated invitation records and selected detail. Status reflects actual invitation history (pending, accepted, cancelled/superseded or expired); selected access terms are labelled requested access, not a live grant.
- Project name appears only when current shared-project and contact context is verified by the existing authoritative batch. No invitation token, hash, acceptance link or private project data is exposed. No mutation buttons yet.

## Checks

- SQLite final: 1,068 passed, 25,168 assertions, 140 skipped (1,208 total).
- PostgreSQL focused: 2 passed, 287 assertions; zero missing foreign-key indexes.
- PHPStan zero errors, Pint, TypeScript, SSR/client build, Vite+ 1,588 formatted/625 linted; 7,487 EN/FR keys; module refs 0, token check clean; 11 Node tests (10 navigation and dynamic columns).
- Actual existing client invite acceptance lifecycle still passes. Register verifies pending and accepted, expired before legacy reissue, cancelled/superseded, search miss, unknown selection, independent denied staff and no token fields. Legacy reissue explicitly supersedes expired invitation; test reflects actual state, not an assumed expiration.

## Screenshots

Actual synthetic English desktop 1440px and French dark phone 390px, all four states and accepted filter, no document overflow or browser errors. Corrected translated labels and requested access wording after reviewing first captures; final screenshots inspected.

## Self-review against the guide

Shared summary, Panel, avatar, filters, attached workspace navigation and status controls. No duplicate menu or invented mutation.

## Data

One additive permission migration. Synthetic mail faked; no live invitation or deployment.

## Speed

20 per page, scoped summary, batched project and contact context. No per-row provider or private asset request.

## Questions and gaps

Independent client invitation issuance/revocation must retain issuer authority at queue delivery and acceptance. Account security and remaining route families follow separately.
