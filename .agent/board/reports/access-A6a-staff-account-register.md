# A6a — Staff account register

## Delivery

A separate Team accounts entry under Access opens a paginated staff-membership register with real active/invited/suspended totals, search and status filters. The account inspector shows the organisation membership and email verification state, current team memberships (not role grants), and separate role/individual-grant tabs only when their corresponding resource permissions are allowed. The summaries contain up to 20 recorded entries and link to the actual authorized registers for detail. Client-only identities, account credentials and personal security controls are not exposed.

The canonical `access.staff_accounts.view` permission governs the route and sidebar independently. The additive migration and new organisation bootstrap map only existing `members.manage` and `access.manage` authorities to the concrete view permission; no wildcard, role-only administration or scope expansion is granted by migration. The existing membership status/invitation workflows remain in place until their new independent gates and workflows are implemented.

## Verification

The first test reproduced the missing permission, then the missing Inertia page, before implementation. Final tests cover unrelated role readers, unit-only readers, foreign tenants, selected staff data, role and grant redaction, same-day team membership and status filtering, plus idempotent concrete-only upgrade mapping. Whole SQLite: 1,055 passing, 24,666 assertions, 140 skipped. PostgreSQL targeted staff/history/roles: 4 passing, 184 assertions; missing foreign-key indexes 0. PHPStan 0, TypeScript/SSR, module isolation 0 refs, token and translation catalogues (7337 per language) passed. Staff navigation tests 7/7. The populated synthetic SQLite fixture migrated successfully; the same-day date comparison was corrected after browser inspection. Actual Chromium owner reviewed the account, team, role and direct-grant tabs, then filtered the suspended account. A French/dark read-only account at 390px had the correct singular/plural labels, no horizontal overflow, no role or grant tabs, and a denied direct role route. Desktop and phone screenshots were inspected, with zero page errors.

## Remaining work

Independent team invitations, status changes, account-wide security administration, staff and client histories/entitlement controls are separate subsequent slices. This is a read-only staff register, not a completed lifecycle. No production data or deployment changed.
