# Workspace production deployment checklist

`compose.yaml` and `.env.example` are local development starting points. Sail bind-mounts source,
uses Mailpit, and ships local service defaults, including development object storage with permissive
CORS. Do not expose or repurpose that stack as production. This repository does not provision a host.

## 1. Prepare a release and check effective settings

Build one immutable release matching the green CI revision. Provision PostgreSQL and Redis privately;
set authenticated Redis transport and verified PostgreSQL TLS appropriate to the host, with explicit
database and service identities, least privilege, and network ACLs. Keep cache and queue namespaces
separate from other environments. Supply production secrets through an approved secret store, never
CLI arguments, CI logs, the image, a shared environment example, or the web root. Keep the original
APP_KEY stable and escrow it in a restricted recovery system; configuration cache files contain
secrets and need appropriate protections too.

Set production/debug-off; use the exact public HTTPS origin as APP_URL (no path or trailing slash).
Use Secure, HttpOnly, SameSite=Lax, host-only and encrypted sessions (database; scope path
`/`). Redis remains required for cache and queues. The account session list and removal controls require the database session store; use the configured PostgreSQL connection and migrated sessions table. Verify individual and bulk removal in separate nonremembered browser sessions. Remembered sign-ins may create a new session and already-authorized requests may finish; session removal alone does not revoke those credentials. Keep HTTP port traffic out of the application and only expose `public/`. Set `MAIL_MAILER=smtp`
and a real relay/sender; do not use the log mailer for bearer links. For the current local-disk storage
binding, mount private and public media durably under the paths below. See deployment checks before
mutating data. Use a separate migration identity if possible.

After preparing effective settings and without replacing a running release, run on that candidate:

```sh
php artisan config:cache
php artisan route:cache
php artisan workspace:production-preflight --origin=https://workspace.example.com --topology=direct
```

The command checks only local configuration, does not connect to services, and never prints values.
It cannot attest to key continuity, active TLS, storage availability, route matches, cookies,
workers, deliverability, reputation provider access, logs, or backups. A success is not a release
approval. The direct topology flag is an explicit operator declaration; it does not configure
or detect ingress. With no project-owned trusted proxy configuration, use it only where the
external web server passes direct secure request context to Laravel. If a load balancer/CDN
terminates HTTPS and the app requires forwarded headers, stop before deployment: configure
supported trusted-proxy handling for explicit ingress addresses and the observed header contract,
strip and replace inbound forwarding headers, and block direct access to the backend. Never trust
arbitrary addresses/headers. Configure the ingress to reject unexpected hosts and use the canonical
origin. Verify Host and scheme manipulation cannot alter URL generation, cookies or throttling.
HSTS/CSP are not configured by this command; require an ingress decision and browser tests.

## 2. Migrate the approved target, then promote

1. Retain the previous immutable artifact and the tested rollback instructions. Review candidate
   migrations for compatibility with both versions. Where incompatible, use a write maintenance
   window and a tested recovery/reconciliation plan; do not assume that rolling back PHP restores
   a previous schema.
2. Verify the approved PostgreSQL server/database, schema and migration identity out of band;
   confirm the candidate's effective cached configuration points there without logging secrets.
   With the rest of production blocked from unplanned changes, record
   `php artisan migrate:status` and compare pending migrations to the approved revision. Before
   migrating, take a consistent PostgreSQL and file-store backup or restore point and record it
   with its tested recovery procedure. Stop if the target, plan or backup differs from approval.
3. Run `php artisan migrate --force --no-interaction` from the candidate only on that approved
   target using the migration identity. Immediately record `php artisan migrate:status`, require
   no unexpected pending migrations, and confirm compatibility checks. Never seed production or
   run `migrate:fresh`, `migrate:refresh` or `db:wipe` there.
   After a committed logical restore or a bulk ledger import, complete the
   [ledger statistics gate](deploy/staging/README.md#ledger-statistics-after-restore-or-bulk-import)
   before promoting or reopening traffic. Ordinary code releases do not need
   a redundant manual analyze. The app runtime does not perform database maintenance.

4. Promote the candidate artifact and gracefully switch supervised workers to it. Run the host
   checks below before reopening writes. If promotion fails, revert to the retained artifact
   only when its compatibility with the current schema is confirmed. Otherwise keep writes
   paused and follow the approved restore/forward-fix plan; reconcile writes made since the
   restore point before reopening.

## 3. Verify public ingress, invitations and secrets

On staging and after a controlled release, check HTTPS and `/up` (liveness, not dependency proof);
check login and CSRF-valid public registration GET/POST remain closed; check Secure/HttpOnly/Lax
cookies in the browser. Use dedicated test identities and an approved mail sink or test mailbox;
prove fresh invite, password reset, signed verification, existing user sign-in, and authorized
project acceptance/revocation over the exact canonical origin. Verify SMTP TLS, sender identity,
SPF/DKIM/DMARC, bounce/failed-job handling, and ensure none of these tests involve real recipients.
Existing public contact and career submission forms are separate from account registration.

Invite-only settings require both effective config flags `workspace.public_registration` and
`workspace.web_organization_creation` to be false. The current implementation derives both
from APP_ENV, and the preflight checks their resolved values (including when config is cached).

Bearer URLs are sensitive before the app can send `no-store` and `no-referrer`. Disable raw request
URI/query/body/header capture (including Cookie, Authorization and forwarding of complete URLs) for
these routes at the edge, load balancer, reverse proxy, origin, application logs and APM/analytics.
Log method, fixed route template, status, opaque request ID and duration only:

| Sensitive route                                                                | Safe log route label          |
| ------------------------------------------------------------------------------ | ----------------------------- |
| `GET /invitations/{token}`                                                     | `/invitations/{token}`        |
| `POST /invitations/{token}/accept`                                             | `/invitations/{token}/accept` |
| `GET /portal/invitations/{token}`                                              | `/portal/invitations/{token}` |
| `GET /reset-password/{token}`, `POST /reset-password`, `POST /forgot-password` | Matched route template only   |
| `GET /email/verify/{id}/{hash}` (query contains signature)                     | `/email/verify/{id}/{hash}`   |
| `DELETE /settings/sessions/{sessionId}`                                        | Matched route template only   |

Use an unmistakable synthetic sentinel and confirm it is absent from all request/error traces,
including rejected/malformed paths; test redirects and failures too. Do not capture request bodies on the token-free `GET/POST /portal/invitation`, or the linked sign-in
and two-factor challenge flow: session cookies, credentials, recovery codes, login metadata,
invitation IDs and redirect context must stay out of logs. Do not retain SMTP message
bodies or log reputation provider request paths. Confirm only operational metadata remains.

Production password validation calls the password reputation provider over HTTPS. The installed
framework fails open on provider errors, and connection delays can block the request temporarily.
With approved egress, verify successful responses using synthetic credentials and monitor latency
and unavailability without logging prefixes. Policy on fail-closed behavior requires a separate
decision; this checklist does not change policy.

## 4. Supervise workers and restore the full application

Run separate supervised workers from the same release and with the same secret bindings as web.
For example, start `queue:work redis --queue=mail --tries=3 --timeout=60` and
`queue:work redis --queue=default --tries=3 --timeout=60` with automatic restart and alerting.
Ensure the default worker subscribes to the exact configured `REDIS_QUEUE` (default `default`);
`mail` remains a separate explicitly named queue. Confirm each effective worker timeout is below
`REDIS_QUEUE_RETRY_AFTER` (default 90 seconds), supervisor stop
grace exceeds the longest job, and worker reload during releases is graceful. Check the shared
cache delivers `queue:restart` signals and replace/restart worker processes on release switch.
Monitor queue depth/age, worker heartbeat, failures and safe retries; do not replay failed
invitations blindly. Add workers for exports/imports only when workloads actually use them. Run
`schedule:list` against the exact candidate: personal recurring to-dos register an hourly task that
hands work to the default queue. Review the scheduled tasks, elect one scheduler per data and cache
target, and monitor both scheduling and worker execution.

Private media lives in `storage/app/private`; published media in `storage/app/public`. Expose
only `public/storage` to the latter (`storage:link`); verify permissions and persistent volumes.
Changing only FILESYSTEM_DISK to s3 does not move explicitly bound Media module disks.
Back up a consistent PostgreSQL restore point plus both file stores and preserve the **original**
app key separately under access control. Agree RPO/RTO and migration rollback/reconciliation before
deploying. Rehearse recovery into isolated storage/DB under new service identities with outbound
mail/workers disabled; measure recovery, check tenant access and restore a private and a public
file, prove decryption with the original key, and review any pending invitations/jobs before
allowing work to resume. Never restore into production as a test.

## Evidence boundary

Local, isolated PostgreSQL/Chromium rehearsal covered cached routes/config, `/up`, registration
closed, and a synthetic client invitation through a local mail catcher in testing mode. A separate
isolated Redis runtime passed Predis cache read/write plus a queued job executed by a separate worker;
scheduler list/run found no work. Those runs did not verify the real host, live SMTP, production
reputation egress, upstream redaction, persistent storage or an actual backup recovery.
