# T14: First-time client portal invitations

## Scope and behavior

Staff with current organization-wide `portal.manage` can open Client spaces
and invite a contact linked to the selected project's client account. This
uses the CRM contact's address; there is no global account picker, caller-
supplied user ID, or recipient email override. The old direct web grant
creation route returns 404. Legacy active grants, link resend, role change,
preview and revoke retain their existing functionality.

The invite action provisions or reuses an account through the shared identity
resolver, without granting staff membership, modifying an existing account,
or creating tenant access. It queues the same invitation acknowledgement for
new and existing eligible contacts. The mail contains the short-lived
(48-hour maximum) one-use link and ordinary password recovery/verification
instructions. The email job is encrypted and enqueued after commit; it
rechecks the intended user, current contact email, account/project scope,
sharing, expiry, pending status and current issuer authority before sending.
Notifications were faked in this lane.

The initial email URL records only the SHA-256 fingerprint in the server
session and redirects to a clean URL. The pending table also stores only
the fingerprint; API props and audit records do not contain the bearer
token. The clean browser screen requires signed-in verified identity and
does not disclose other recipients. Acceptance is a separate CSRF-protected
POST bound to the displayed invitation ID, so switching tabs cannot cause
an older preview to accept a newer token. It rechecks the recipient's
current verified email and user ID, external-user scope, issuer authority,
contact binding, sharing and expiry under transaction. Grant creation and
one-use consumption occur in the same transaction. An active grant blocks
new issuance, and a grant that appears during the invitation window blocks
delivery/preview/acceptance rather than accidentally reporting successful
acceptance. The existing contact, role and expiry remain unchanged and the
link is not consumed. Staff can follow Manage existing access or use the
grant's existing management controls; once revoked, the contact can be
reinvited.

Reissuing supersedes pending links for the recipient/contact on the project.
Staff can view and cancel outstanding invitations. Revoking an active grant
also cancels current pending links for that user/project. Recipient-first
row locking keeps issue/accept/existing-grant revoke ordering consistent.
The migration is additive and gives project/contact/issuer organization-scoped
foreign keys and lookup indexes.

## Evidence and deployment limits

- Red: the previous app had no pending-invite endpoint. Exact Portal,
  auth-admission and legacy-flow tests passed in disposable SQLite memory:
  **8 passed, 465 assertions**. An additional red/green conflict regression
  covers active-grant denial, a conflicting role/expiry/contact created
  after issuance, and revoke/reinvite.
- Covered real Laravel route tests: unauthorized issuers, missing global
  picker, old web grant closure, foreign contact, recipient overrides,
  notification scope, fingerprint-only session, no early grant, wrong
  user, actual broker reset and mailbox verification with fake notification,
  wrong displayed ID, one-use acceptance, loss of issuer authority,
  supersession, expiry, explicit pending cancellation, existing-grant
  revocation, legacy grant handling and no staff membership.
- PHP lint, scoped Pint and scoped PHPStan passed on application code,
  migration and typed regression. The existing external-workspace Pest
  fixture is not in PHPStan's normal paths and was included in Pint and
  runtime tests. No owner database, real SMTP, or deployment was touched.
- Isolated production-mode PostgreSQL 17/Chromium rehearsal: fresh migration,
  audit reported zero missing FK indexes. In actual Client Spaces the admin
  selected a synthetic CRM contact, submitted the invite and saw the pending
  row before any grant existed. One real database queue worker delivered to
  a loopback-only SMTP catcher; the serialized queue payload did not include
  the raw token. A different verified client got a clean-URL 404 and no
  project details. A normal reset request reached the local catcher.
  The production browser run stopped at an unexpected external password
  reputation dependency blocked by the sandbox; it did not verify correct
  production reset, acceptance or revoke. No live SMTP or owner data was
  used and this is not a production approval.
- **Distinct normal testing-mode rehearsal:** fresh clone and disposable
  PostgreSQL 17 with the final backend, existing built frontend assets,
  Chromium, and loopback SMTP. The preflight verified the test password
  policy did not use external reputation and that SMTP was loopback; this
  was not a production-provider bypass or a production pass. The admin
  issued the invite; the database worker delivered it; the wrong identified
  account was denied; the right client set a password through the real broker,
  verified using the signed message, saw the 390px clean acceptance page and
  was denied project access until accepting. PostgreSQL showed one reader
  grant and no staff membership. Unrelated project and replay were denied.
  The admin revoked in Chromium; access was immediately denied and there
  were no JavaScript page errors. The existing asset build has the first
  acceptance UI; this does not verify later existing-access link copy or
  production branding/shell changes. The inherited console label saying
  production on the first line of this run is stale; the testing preflight
  and service setup identify this separate run.
- Pending release gates: PostgreSQL rollback/reapply and concurrent lock
  rehearsal; production-approved provider/egress configuration and exact
  hosted/bilingual release proof. Protect web/access logs for the emailed
  bearer URL path as part of host readiness; ordinary app props, audit rows
  and session do not contain it.

## Final shell and cached-production smoke

The rebuilt client invitation page and guest login were tested in Chromium at 390 pixels: no staff shell, workspace search or overflow. Correct acceptance reached the authorized project in the existing ClientShell. The owner received the corrected mobile screenshot.

A distinct disposable production-mode clone loaded config:cache and route:cache successfully, preserved named registration helpers and invitation routes, returned /up 200, GET registration 404 and CSRF-valid POST registration 404 with no identity created, and showed no Create account action on sign-in. Array mail was configured and no external reset/reputation request was attempted. This verifies cached application policy, not real hosting, reputation service connectivity or recovered production secrets.
