# Access A8a — staff password recovery

## Scope and decisions

- The Staff account inspector has a separately permissioned Security tab. Recovery actions use `access.staff_security.view` and `access.staff_security.request_reset`, in addition to Staff account view. Existing concrete full access administrators receive the new grants; member and role managers are not automatically widened.
- An authorised administrator can request reset instructions for another active verified staff member. Protected/self/foreign targets are denied and a reason is required. The recipient alone receives Laravel's private reset link and chooses their password; this action does not change the password, roles, membership, other organisation access or client entitlements.
- The encrypted mail-queue job contains IDs only, is dispatched after commit and rechecks current actor, role authority and target identity before using Laravel's password-reset broker. The broker owns token generation, expiry and throttling. Requested and sent are separate access history events; neither contains a password, reset token or link.

## Verification

- Full SQLite: 1,063 passed, 24,820 assertions, 140 skipped (1,203 total).
- PostgreSQL: seven focused tests, 154 assertions, no missing foreign-key indexes.
- PHPStan zero errors, Pint, TypeScript and final SSR build, Vite+ 1,574 format/621 lint files, EN/FR 7,401 matching keys, module/token and eight staff navigation checks passed.
- Actual synthetic Chromium desktop: selected staff Security tab, required reason, requested recovery with array mail, verified distinct requested/sent audit events. The read-only French dark phone lacked Security control. Reviewed final French dark 390px confirmation after correcting joined name/email; no horizontal overflow or browser errors, cancelled without sending. No real email.
- Tests verify password and membership unchanged, protected/self/foreign target denied, and removal of the sender's authority before a queued job prevents delivery.

## Remaining

Session revocation requires separate account-wide authority; do not treat organisation membership authority as permission to sign someone out of an unrelated client or organisation account. No admin-chosen passwords, session identifiers or recovery credentials are exposed. Multiple scoped assignments per invitation, client accounts and entitlement controls, remaining resource route migration and source audit are still separate work. No deployment.
