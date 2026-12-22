# T14: Staff invitations by email and private password recovery

## Access workflow

Team access now sends an invitation directly to the address entered by an
authorized administrator. The endpoint normalizes that address and uses
`App\Support\InvitedIdentity` to reuse its one matching account unchanged or
create only an unverified identity with an unrevealed random password. The
same queued response applies either way; no account directory or signup
control is added. The existing manual invitation remains a compatibility
path. It requires the same authority, and does not provision an identity.

The staff invitation remains tenant- and email-bound, expiring, and
single-use. It stores the token hash, not the bearer token. The notification
is sent on the encrypted `mail` queue after commit; before delivery the
worker rechecks expiry, current grantor authority, the correct recipient
and the live token hash. The mail asks a new user to set their password
through the normal password recovery screen, then verify their mailbox
and return to the invitation link. Neither delivery nor verification
grants membership. Sending another invitation to an address supersedes
its previous unaccepted token in this organization. There is no exposure
of invitation metadata to a verified but mismatched signed-in account.

Staff invitations offer only roles the administrator may actually grant
and apply that restriction on the server when issuing and redeeming.
Org-wide `access.manage` keeps its extant owner semantics. Other permitted
invite administrators cannot grant more org-wide permissions than they
hold. A suspended membership cannot be restored via an invitation. The
existing invite permissions, tenant limits, verified email and role
assignment checks remain; account preparation never bootstraps a tenant.
The UI and email use translation keys; dictionaries are integrated by
the release owner. The client pending-grant flow is a separate lane.

## Recovery behavior

Fortify keeps its existing verification, token rotation/expiry, broker
cooldown and ordinary reset email. For well-formed requests, successful,
unknown-user and broker-throttled responses have the same redirect/JSON
acknowledgement. Wrong-recipient, invalid and replayed reset tokens return
one generic failure. Public recovery POSTs now share a 20/minute per-IP
and 5/minute per normalized-address-and-IP per action limit; neither limit
depends on user existence. The hashed rate key avoids retaining address
text in the shared limiter store. No registration or organization creation
control was loosened. This removes visible response differences, not a
claim about network/transport timing on a real deployment; Laravel's
existing broker timebox is unchanged.

## Evidence

- Red tests caught the old manual-link response and role-scope failure,
  the account-dependent recovery response and the missing public
  request limiter. SQLite `:memory:` green: auth and Access feature suites
  **43 passed, 339 assertions**.
- Exact HTTP tests verify owner email invitation without early role,
  fake mail intended recipient and queue metadata, reissue invalidation,
  no wrong-login invite details, normal password setup and mailbox
  verification, token replay, denial after inviter suspension, and denial
  for the intended staff user if their membership was suspended. Existing
  Access token and production admission regressions also pass.
- Recovery JSON and web responses were checked for known/unknown accounts,
  broker cooldown, normalized-address 429, misbound token, successful reset
  and replay. All outbound notifications were faked. Scoped PHPStan,
  Pint, lint and TypeScript passed; no owner database or real messages.
- Remaining deployment evidence: verify translated invite and password
  screens under browser/Mailpit and the selected release on PostgreSQL
  and the supervised queue. Verify the job consumes an encrypted
  after-commit payload and staging SMTP/link configuration. This report
  does not claim the separate Portal lane or a live deployment passed.
