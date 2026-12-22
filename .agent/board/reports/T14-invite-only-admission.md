# T14: Invite-only admission and operator fallback

The owner selected invited staff and clients only, with contact and careers
forms still public. This slice enforces the server policy and establishes a
bounded operator fallback. It is **not** completion of the in-app onboarding
experience.

## Production behavior

- Public Fortify registration page and valid submission both return 404.
  Sign-in and client entry no longer advertise creating an account. Named
  routes remain registered for generated Wayfinder actions and route-cache
  stability; these server guards are not frontend-only. Development
  `APP_ENV=local` and automated `testing` retain current self-signup; unlisted
  environments default closed.
- Browsers cannot create arbitrary production organizations, even after
  email verification. The Access organization directory still works, but
  its tenant-creation form is absent. Active owners continue managing their
  existing organizations under the same membership and permission checks.
  The operator creates new organizations with the existing Access bootstrap
  action, founding owner role and audit event.
- Public contact and careers routes plus ordinary login, password reset,
  email verification and existing Access/Portal access rules are unchanged.
  Existing accounts and grants are not altered. Deployment should not use
  `APP_ENV=local` as a workaround.

## Authorized operator fallback (bootstrap/recovery, not routine invitations)

1. Verify the environment and intended email/name with the accountable
   staff or portal administrator. Do not use an owner database for testing.
   A deployment operator may run
   `php artisan workspace:provision-identity recipient@example.org "Recipient" --confirm`
   in the intended production deployment. This creates a single unverified
   account with an unrevealed random password. Existing identities, including
   existing case variants, are not reset or changed. No membership, role,
   tenant, grant, token or outbound email is created; an operator event records
   the account ID. Review access-controlled operator logs.
2. With the relevant communication authorization, instruct the recipient
   to use the normal password reset and sign-in screens. The password broker
   sends to the account email, expires and invalidates the reset token when
   used. The person then verifies that mailbox through the ordinary signed
   email verification flow. Do not print tokens, set a password on their
   behalf, or mark email verified from the CLI.
3. An authorized staff admin still creates the original Access invitation
   and securely supplies the expiring one-time link. Verification alone
   grants no staff role. The verified recipient must sign in as the invited
   address and redeem the token to receive the intended membership.
   A client manager instead grants the existing account to the intended
   project/contact. Confirm the selected address is the CRM contact's
   intended account before authorizing the grant: the existing grant action
   allows distinct identities for the same CRM contact. The client
   receives no staff role and only sees their live grant.
4. For a clean first install or another explicitly authorized tenant, after
   the intended founding owner verifies, a deployment operator may use
   `php artisan workspace:bootstrap-organization owner@example.org "Organisation" organisation XOF --confirm`.
   The command refuses unknown, ambiguous or unverified accounts, invalid or
   duplicate slugs, and an inactive Access implementation. Do not run demo
   seeds or provision someone because they submitted a public form.

## Verification and outstanding work

Local isolated SQLite regressions cover closed GET/POST and CTA without
creating a user or dispatching mail, unchanged local/testing registration,
new staff operator fallback from password reset through email verification
and one-time staff redemption, owner existing Access and server/UI policy
against arbitrary organization creation, and a new client's identity,
verified login, authorized scoped grant, denial before grant, denied staff
access, and immediate revocation. Notification fakes were used; no external
mail, production host or owner database was touched. The existing wrong-email
and expiry staff invitation checks and public careers check are included
in the focused run (**10 passed, 222 assertions**). Scoped Pint and PHPStan
passed; separate configuration evaluation confirmed production/staging
closed and local/testing open for both flags. Main host cached-config/route
and deployment evidence
is separate; see `T14-production-host-readiness.md`.

**Follow-up before calling onboarding done:** authorized workspace admins
must be able to invite new staff and clients by email from the app without
an operator. Extend Access under its existing invitation-role authorization,
and Portal under `portal.manage` with selected project and contact scope.
Do not promote a CRM contact or match arbitrary account IDs silently as part
of first-time onboarding. Use a short-lived, single-use, hashed, email-bound
authorization per invited destination; validate recipient, permissions,
expiry/revocation and selected project/role again when accepted; make
resend/revoke explicit and idempotent. Reuse normal credential setup and
mailbox verification; neither onboarding route may expose general public
signup or bootstrap a tenant. Add authorized/unauthorized admin, recipient
mismatch, replay, expiry, revocation, duplicate/concurrent acceptance,
tenant/project isolation and real browser/mail-catcher evidence. Existing
staff/client access paths must remain backward-compatible. Hosted rollout
and actual mail-provider handling remain pending.
