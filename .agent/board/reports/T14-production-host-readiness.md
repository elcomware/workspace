# T14: Production host readiness and recovery runbook

**State: preparation only.** This is not go-live approval. No host was
accessed, no services were configured, no account or tenant was created,
and no live mail, backup, restore or deploy was performed for this report.
The owner selected invite-only staff and client accounts with public contact
and careers forms. Public tenant creation is not part of that release policy.
See `T14-invite-only-admission.md` for the operator fallback and remaining
self-service invitation workflow.

## Verified in source and isolated rehearsals

- Auth, route, queue, storage and setup files examined in the local checkout
  match the corresponding file blobs on reviewed main
  `305e10ae70570f5d93a1c04555dbb5db53da7c76`. Recheck the selected release SHA
  on deployment; source checks are not host checks.
- `config/queue.php` defaults to database; the sample environment selects
  Redis. DB and Redis reservation defaults are 90 seconds, after-commit is
  false at the connection level, and failed jobs use the configured
  database-backed store by default. The explicit after-commit flag on portal
  mail does not change the behavior of other jobs. `routes/console.php`
  enables a **development-only** foreground listener for
  `mail,default,exports,imports` with timeout disabled.
- Prior isolated evidence: T14 portal invitation report verified PostgreSQL,
  Redis and loopback SMTP including rollback/revoke/expiry. T14 media
  rendition report verified an actual PostgreSQL-backed database worker,
  a failed private-storage write, resumed retry and matching rendition hashes
  after recovery. These are synthetic, provider-independent rehearsals.
- `bootstrap/app.php` registers `/up`; this is a process/bootstrap probe,
  not evidence that mail, a worker, PostgreSQL, or storage is healthy.
  `docs/Setup.md` has local setup plus a high-level production gate, not a
  complete supervisor or restore recipe.

## Identity and tenant creation: two independent decisions

**Current behavior.** `config/fortify.php` enables normal GET/POST registration;
`CreateNewUser` creates an account, not a staff membership or portal grant.
The login/portal login both receive Fortify's `canRegister` value. Staff tokens
(`GET /invitations/{token}`, `POST /invitations/{token}/accept`) require
`auth,verified`; `AcceptInvitation` matches the verified email, expiry and
one-use token and only then applies the existing organization membership
and role rules. The staff create form returns an invite link to the inviter.
Portal grants currently require an existing user ID; `GrantPortalAccess`
checks project and contact/account scope, and existence of that user, but
does not require the user email to equal the contact email. Queued portal
mail opens `/portal`; that page requires sign-in and verification before
showing projects, and project access still requires the recipient's live
grant. Public EN/FR contact and careers POSTs remain anonymous and throttled;
neither creates a login. Separately, `POST /work/organizations` is currently
`auth,verified` and throttled, so any verified account (including an external
client) may bootstrap a **new** organization, not enter an existing one.

| Policy                                                         | Behavior and launch implications                                                                                                                                                                                                                                                                                  |
| -------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Invite-only identities (recommended for a staff/client launch) | Close public GET/POST registration in production, leave local/testing defaults unchanged, and retain login, password setup/reset and email verification. First provide operator provisioning; otherwise new staff and client invites only work for people who already have accounts.                              |
| Public signup, private tenant creation                         | Verified users can create identities but cannot bootstrap organizations without a separate platform permission or operator action. Staff and client access still requires existing authorization. Define what a signed-in user without access sees; explain awaiting access rather than offering tenant creation. |
| Public self-service tenants                                    | Explicitly allow verified signup **and** tenant creation. This is a different service model requiring abuse controls, quotas/support/retention rules and separate owner approval. Do not infer it from a client portal or contact form.                                                                           |

**Provisioning proposal, not implemented.** Establish a documented,
deployment-operator-only path (a minimal CLI command or an approved identity
provider). Verify the intended staff/client address against a trusted request
before provisioning. Create only an unverified account with an unusable-by-user
random initial secret: don't display or log a password, mint a magic bypass
link, mark the address verified, grant membership, choose a tenant, or send
mail implicitly. A separately authorized operator can direct the verified
recipient to the standard password-reset flow; before access the recipient
sets the password and verifies their mailbox. A staff administrator then
uses today's invitation/acceptance flow, or a project manager with
`portal.manage` grants the intended client account; confirm that client's
user address and CRM contact are the intended pair. Avoid re-creating an
existing user or changing their password: treat duplicates as a separate
review, with concurrent uniqueness handled by existing database constraints.
For a clean first install, bootstrap the first organization/owner via a
separate audited operator procedure, not public registration or demo seeds.

**Implementation acceptance, after policy confirmation.** Boot a separate app
with each environment/flag before routes are registered, also exercise
cached routes/config and production build/Wayfinder: `auth/register.tsx`
currently imports the generated register action, so disabling Fortify route
registration can affect build-time helpers. Verify production blocked GET
and valid POST (no user/session/mail on block), explicit opt-in, and unchanged
local behavior; both staff and portal login CTA agree with the server policy.
Cover password reset, real email verification, wrong email/expired/replayed
staff tokens; correct staff membership only after redemption; pre-provisioned
client with active grant, revocation/expiry, unrelated project denial, and no
staff access or tenant bootstrap through an ordinary client. Verify privileged
tenant bootstrap succeeds only through the approved policy; new-tenant
restrictions must not alter a legitimate member's legal entities/workspace
navigation. Confirm anonymous EN/FR contact and careers still render/submit
with no signup. Use synthetic identities and a mail catcher, not recipients.

## Host configuration and queue gate

1. Record exact release and rollback artifact, hosting/PHP/PostgreSQL/Redis
   versions, operator and maintenance window. Point the HTTPS vhost at
   `public/` only. Use dedicated least-privilege services; set
   `APP_ENV=production`, `APP_DEBUG=false`, the correct HTTPS `APP_URL`, secure
   session cookies/domain, and secrets from the host's secret store. Retain
   the deployment's original app key; never rotate it as part of normal
   setup. Do not run starter/demo seeds or reuse demo/log mail on production.
2. Pick Redis or database queue explicitly in the production configuration.
   For Redis, supervise queue workers under the application service account
   and release directory using systemd/Supervisor or the platform equivalent.
   Start, for example, a dedicated mail worker
   `php artisan queue:work redis --queue=mail --tries=3 --timeout=60` and a
   separate general worker
   `php artisan queue:work redis --queue=default,exports,imports --tries=3 --timeout=60`,
   **only if verified against the host's effective job limits**. Current
   media job timeout is 60 seconds and Redis/DB reservations default to 90;
   all effective worker/job limits must be lower than reservation, and
   supervisor shutdown grace must exceed the longest permitted job. Verify
   PHP `pcntl`, actual connection, fail-store tables and backoff settings.
   Never deploy with the development `--timeout=0`; future heavy jobs need a
   measured isolated queue and safe reservation, not a timeout copied from
   this example.
3. Record per-queue worker health, oldest waiting age and failed count, and
   alert ownership. Separate mail from long work. Verify graceful worker
   restart on deploy/config changes via the same shared cache and confirm
   replacement process is using the new release. Observe a synthetic
   enqueue with worker paused, delivery only after resume, failed job
   recording and a controlled retry. Inspect failed payloads as restricted
   data; never blindly replay bulk mail or integration jobs. Configure a
   host-specific retry/review procedure and tested production mail provider
   delivery, including bounce/diagnostic visibility.
4. Set and test the real storage backend. The app defines both S3 and local
   disks, but `MediaStorage::PRIVATE_DISK` is **local** and
   `PUBLIC_DISK` is **public**, not the configured default disk. Changing
   `FILESYSTEM_DISK=s3` alone does not migrate Media. Mount shared persistent
   private/public storage for web and workers, or verify an explicit Media
   storage migration/backend change; keep private objects outside public
   web roots and verify only approved derived/public files are visible.
   Verify signed/link expiry, restore of a private file, and the scanning
   decision before inviting real users.

## Backup, restore and release acceptance

1. Agree retention and RPO/RTO with the owner. Before the deployment window,
   prepare an encrypted, access-restricted PostgreSQL restore point (plus
   PITR/WAL policy where required), protected persistent private and public
   files/object versions, and separately stored app-key/secret references.
   Record release SHA, backup UTC timestamps, source service names, version
   and checksums or object-version manifest. Coordinate database/asset
   consistency (quiesced write window or tested consistent restore point);
   a usable DB dump alone cannot restore file bytes. Don't put credentials
   or backup artifacts in source or public web directories.
2. Restore **only** to a fenced disposable host/database and private bucket
   or volumes; verify target identity and emptiness before write steps.
   Block outbound mail, webhooks and integrations; use non-production
   credentials/routes/catchers and keep workers stopped until queue
   isolation is confirmed. Never restore into a production target to test.
   Recreate public storage link/config without exposing private bytes.
3. Capture restore elapsed time and recovery point from recorded test events.
   Verify `/up` plus a real authenticated request, roles and tenant isolation,
   synthetic portal grant and denied cross-project access, private stored-byte
   checksums and a media download, and a representative Finance export
   (including beyond 500 rows). Compare database counts and a representative
   checksum manifest. Reconcile pending jobs explicitly: restore/replay only
   as policy permits, with external side effects kept off in the rehearsal.
4. In staging, verify the selected release installs, migrations apply on a
   restored copy, config/routes and assets build under the chosen signup
   policy, Redis/DB/SMTP/storage checks pass and workers reload. Keep the
   rollback release ready; do not assume a code rollback reverses database
   changes. Rehearse a schema-compatible previous release or isolated backup
   restore as appropriate and retain evidence. Require exact hosted CI,
   approved identity/tenant policy, measured restore/RPO/RTO, supervisor
   and mail evidence, and named go/no-go owner before real access.
