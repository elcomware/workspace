# Access A7c — scoped staff invitations

## Scope and decisions

- Staff invitation wizard can select an organisation-wide, business-unit or team role. The chosen scope is visible on review, in the invitation register and on the verified recipient's acceptance page. This slice supports one assignment on an invitation; multiple assignments remain separate work.
- Unit and team are mutually exclusive, tenant-bound, and foreign-key constrained. Explicit team admission requires independent current team-management authority at issuance and acceptance; the notification also rechecks it. The recipient joins the selected team only after verified acceptance. Existing active membership is not duplicated; a suspended account is not restored by invitation.
- The scoped token is deliberately separate from the legacy token hash so an earlier application release cannot accept the link as an organisation-wide grant. Roll back only with scoped issuance paused; older screens do not understand scope. Both hashes are excluded from projections.
- No self-invitation, protected role assignment, foreign scope or unauthorised supersession. Resending another issuer's pending invitation requires revoke authority; original expiry is retained in its audit event. Same-day team membership is now recognised across the access resolver, role/grant pickers, staff registers and review scopes using the indexed exclusive next-day boundary.

## Verification

- Full exact SQLite suite: 1,061 passed, 24,805 assertions, 140 skipped (1,201 total).
- PostgreSQL: 16 focused invitation, directory, team scope and grants tests passed, 477 assertions; no missing FK indexes.
- PHPStan zero errors; Pint, TypeScript, SSR build, Vite+ format (1,573 files) and lint (621), translation catalogues (7,391 EN/FR keys), module boundary and token checks passed. Existing eight staff navigation tests passed.
- Actual Chromium synthetic 1586×950: selected Training team, reviewed exact role/scope, submitted with local array mail, pending inspector showed team; French dark 390×844: selected business unit, reviewed it, no horizontal overflow and no browser errors. The mobile preview was not submitted. Screenshots reviewed. Direct acceptance tests confirm exact unit or team permissions, no global permission, verified identity, and independent team admission.
- During verification PostgreSQL rejected an invalid expiry-history state; the original expiry is now recorded in the audit event without violating revocation constraints. A same-day SQLite team admission test exposed a date-comparison error; fixed at the shared authority and directory/query layers and reran the complete suite.

## Remaining

Multiple scoped assignments per invitation, account security, client accounts/invitations, unified client entitlement controls, remaining route families and final migration audit. No real email, production data, provider credentials or live deployment.
