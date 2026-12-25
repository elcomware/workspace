# Workspace staging preparation (operator runbook)

These are **reviewable templates, not an approved or deployed environment**. Use the same
private release archive and recorded SHA for either mode. Read the existing
[deployment checklist](../../DEPLOYMENT.md), which remains the application release gate.
This is a direct HTTPS topology; no reverse-proxy trust or real provider traffic is enabled.
Do not use the development Sail stack, a public staging IP, a production database, a real
mail recipient or a copied production secret. Never seed, wipe, refresh or restore real
data as part of staging rehearsal.

## 1. Build and verify the exact immutable candidate

Use a clean, non-root, isolated builder checked out at the exact green Git revision.
Confirm revision, CI result, compiler/runtime versions, host architecture, package
registries and platform extensions. Restrict build egress to reviewed package registries;
do not reuse user package credentials or their home directory. The build script archives
tracked source before running locked dependency installs in its own temporary workspace.

```sh
deploy/staging/bin/build-release /path/to/clean-checkout FULL_COMMIT_SHA /private/new-artifact
deploy/staging/bin/check-release-archive FULL_COMMIT_SHA /private/new-artifact
```

For a network-restricted builder, populate a dedicated cache from reviewed, exact locked
dependency downloads, with separate `composer/` and `npm/` subdirectories. Do not copy
credential files or user-home configuration. Set `WORKSPACE_BUILD_CACHE_DIR` to that
private cache root: Composer network access and npm online fetching are disabled. A
missing cached package fails the build. The tracked repository npm policy
`ignore-scripts=true` is accepted for the build and excluded from the artifact; other
tracked npm configuration is rejected until reviewed.

Review artifact manifest and archive inventory; do not circulate the private source.
No .env, package credentials, local database, storage data, config cache or real key belongs
inside the archive. Exclude direct access to private source even if it is in the artifact.
The release contains production vendor, built browser and SSR assets, and locked Node
production dependencies. It is checksummed, not claimed to be bit-reproducible across
toolchains. Record separately the approved runtime images and exact digest/architecture,
or native package versions. An artifact built for one native architecture/runtime must
not be assumed portable to another.

## 2. Prepare isolated data and ingress

Provision a dedicated database named `workspace_staging` on an isolated private PostgreSQL
service; use a separate restricted owner/migration identity and least-privilege application
role. The operator must independently verify the service, database, schema and identity
before every migration. A name guard cannot prove the host is staging. Create private
authenticated Redis with verified TLS and staging-only key namespaces; use private TLS
certificates/CA roots trusted by the actual runtime. Configure SMTP to a private test sink
with outbound mail and integrations blocked by network policy. Verify blocked egress.
A staged operator supplies and escrows a distinct stable APP_KEY; do not reuse another
installation's encryption key. Never paste secrets into these templates or logs.

Use a secret-managed env file outside source and document root, mode 0600 or 0640, never
commit it. Bind a real approved private DNS name (e.g. an internal staging subdomain) to a
private interface/VPN, with a trusted valid test certificate. The values below are only
the required configuration contract; credentials, host and origin are intentionally blank:

| Variable                                                    | Required staging value                                                          |
| ----------------------------------------------------------- | ------------------------------------------------------------------------------- |
| WORKSPACE_STAGING_GUARD                                     | staging-only                                                                    |
| APP_ENV / APP_DEBUG                                         | production / false                                                              |
| APP_URL                                                     | Exact approved HTTPS DNS origin (no path/trailing slash)                        |
| APP_KEY                                                     | Separate stable staging encryption key from secret store                        |
| DB_CONNECTION                                               | pgsql                                                                           |
| DB_DATABASE                                                 | workspace_staging                                                               |
| DB_HOST/PORT/USERNAME/PASSWORD                              | Dedicated staging host, port and identity from approved secret store            |
| DB_URL / DB_SSLMODE                                         | Unset / verify-full (trust and verify the CA via operator-installed root)       |
| SESSION_DRIVER / SESSION_ENCRYPT                            | database / true                                                                 |
| SESSION_CONNECTION / SESSION_TABLE                          | pgsql / sessions                                                                |
| SESSION_SECURE_COOKIE / SESSION_HTTP_ONLY                   | true / true                                                                     |
| SESSION_SAME_SITE / SESSION_PATH / SESSION_DOMAIN           | lax / / / unset or null                                                         |
| CACHE_STORE / QUEUE_CONNECTION / REDIS_CLIENT               | redis / redis / predis                                                          |
| REDIS_URL                                                   | Dedicated authenticated rediss:// URL, explicitly verified certificate/hostname |
| REDIS_PREFIX / CACHE_PREFIX                                 | Distinct nonempty values starting workspace-staging:                            |
| REDIS_QUEUE / REDIS_QUEUE_RETRY_AFTER                       | default / 90 (workers use 60s timeout)                                          |
| MAIL_MAILER / STAGING_MAIL_SINK_CONFIRMED                   | smtp / yes, only with verified private test sink                                |
| MAIL_HOST/PORT/USERNAME/PASSWORD/SCHEME / MAIL_FROM_ADDRESS | Approved private sink settings and valid sender                                 |
| BROADCAST_CONNECTION                                        | null                                                                            |
| INERTIA_SSR_ENABLED                                         | false (see SSR gate below)                                                      |
| FILESYSTEM_DISK                                             | local                                                                           |
| LOG_CHANNEL                                                 | staging-discard until a safe redacted application logging channel is approved   |

The included guard refuses unexpected raw and effective database, runtime, cache, transport and queue
configuration, then calls the application's production preflight. It also requires
the effective default disk to be local and the configured Google, HubSpot, GitHub,
Slack bot, cloud storage and external mail providers to be disabled or empty, even
when config is cached. This does not read tenant connections (including stored Slack
webhooks), test egress, verify actual TLS or identify a production host. Keep staging
data synthetic, external egress blocked and SMTP restricted to the verified sink. The staging database name differs
from the freshcheck database intentionally: this is a production-mode configuration
rehearsal, not permission to bypass the freshcheck storage guard. Never run destructive
database Artisan commands here. Rehearsal data must be purpose-built synthetic data.

Render the single nginx template by substituting only the reviewed values below (no
secrets or raw external input). Reject unresolved placeholders; validate with `nginx -t`.
Nginx records only request ID, method, status and duration. Raw error/request details
are disabled for the first private synthetic rehearsal; do not silently call that
production observability. Approve and test a sanitized operational error channel before
production. The 64 MiB request envelope and 52 MiB PHP upload envelope accommodate the
current direct 50 MiB media intake, including chunked uploads; test actual limits and
runtime memory/duration rather than relying on this template. Worker pool sizes are
provisional, not load-test results.

| Placeholder    | Container                        | Native                                |
| -------------- | -------------------------------- | ------------------------------------- |
| @LISTEN@       | 8443                             | APPROVED_PRIVATE_IP:443               |
| @HOST@         | Approved staging DNS host        | Same approved staging DNS host        |
| @TLS_DIR@      | /run/tls                         | Protected operator TLS directory      |
| @PUBLIC_ROOT@  | /app/public                      | /srv/workspace-staging/current/public |
| @FPM_UPSTREAM@ | unix:/run/workspace-fpm/fpm.sock | unix:/run/workspace-staging/fpm.sock  |

**SSR/realtime gate:** current Inertia SSR server defaults to 0.0.0.0:13714 and its
error formatter can include the page URL. The current app also fixes its PHP SSR
upstream to 127.0.0.1:13714. Neither staging template exposes or starts SSR or
Reverb. Before enabling either, approve a loopback-only SSR bind and safe error
redaction, independently verify reachability from PHP only, and repeat public EN/FR
SSR/hydration and secret-bearing log-redaction tests. For container SSR, use a reviewed
same-network-namespace sidecar or explicit approved upstream change, not a public
port. Node image/native runtime must match the release's production dependency
architecture. SSR and realtime are outstanding gates, not silently waived by the
client-rendered staging start.

### Immutable asset transfer

The staging nginx template compresses only built CSS and JavaScript of at least
1 KiB within `/build/assets/` (gzip level 5, negotiated by the browser, with
`Vary: Accept-Encoding`). The one-year expiry remains. Dynamic application
responses and media are not compressed by this origin rule.

On the approved private host, check the same hashed asset with identity and
gzip encoding: both must serve the same decoded bytes and content type, the
compressed response must advertise its encoding and Vary header, and cache
expiry must remain present. Measure cold browser transfers and host CPU at
the approved staging endpoint; do not infer those results from the archive.

### Staging discovery and Access smoke

The staging edge sends `X-Robots-Tag: noindex` for the approved staging vhost,
including static assets, errors, and direct public media under `/storage/`.
That location repeats the header because its existing `nosniff` directive
replaces inherited `add_header` directives. Noindex is defense in depth, not
authentication, and does not guarantee that an already discovered URL disappears.

- At the **approved Access hostname**, test signed out in a fresh browser profile:
  `/en/`, `/fr/`, `/sitemap.xml`, a known synthetic public `/storage/` file,
  and a known protected synthetic download URL. Each must show the configured
  Access challenge or denial, not the app body, sitemap XML or file bytes.
  Inspect the first response and redirect destination, never credentials. A
  denial from Laravel alone does not prove Access coverage. Also verify operator
  approved direct-origin reachability restrictions; do not bypass Access to test routes.
- With an approved staging Access identity, verify those same EN/FR, sitemap and
  synthetic public media responses send `X-Robots-Tag: noindex`. Also check a
  known build asset and missing `/storage/` file; storage responses must retain
  `X-Content-Type-Options: nosniff`. A protected download should return the file
  only after both Access and the appropriate app authorization. Check both the
  origin header in the isolated recipe and the response delivered through Access.
  The Access challenge is served upstream and is not expected to inherit the origin header.
- At a **separately approved production cutover**, verify production uses its
  distinct vhost configuration. On indexable production EN/FR pages confirm
  canonical and reciprocal hreflang use the production host, the sitemap lists
  only production URLs, and the staging noindex header is absent. Keep intentional
  production noindex on private/preview/nonindexable pages. A staging rehearsal
  does not approve production ingress, publishing or DNS.

## 3. Container mode (private application stack)

The compose template uses reviewed prebuilt application and edge images derived from
the **same archive** and requires operator-provisioned private data/sink services on a
dedicated external network. No database or Redis ports are published. Do not attach an
unrelated service to either network. No Dockerfile installs OS packages; the approved
PHP runtime base must already provide PHP 8.4 FPM, Composer lock platform extensions,
the required PostgreSQL/GD-WebP/bcmath/intl/pcntl/openssl support, trusted service CAs,
GNU tar and sha256sum, and the `php-fpm` command; the nginx base must provide nginx, GNU tar, sha256sum and the standard
mime/FastCGI includes. Use exact image digests, architecture-compatible with the
artifact; build contexts contain only the verified archive and respective template
files, not the source worktree or secrets. Use the exact `SOURCE_SHA` and the archive SHA256
printed by `check-release-archive` as `RELEASE_SHA256` for **both** builds; each verifies
the bytes before extraction. Verify both revision and archive label after build. These
labels are consistency checks, not substitutes for reviewed immutable image digests or
a trusted builder. The read-only image guard targets the local rootful Linux
socket explicitly; it will not inspect a remote Docker context. No keys, credentials or certificate material in image
layers. Do not publish private source images publicly.

Provision dedicated named media volumes and initialize the **new empty** private/public
media paths for UID 10001 (application), with public derived objects readable by UID
10002 (edge), never private. Establish expected directory permissions explicitly;
never recursively broaden or change ownership on an existing data store. Validate
host TLS files are readable only by the nginx service account or tightly scoped group.
Render the nginx config outside source. Its only host port is 443 bound to the
approved private IPv4 interface; reject unexpected hosts, forwarding headers and
non-private access. Confirm this binding on the actual Compose implementation.

For the FastCGI boundary, provision a **new dedicated existing** host directory for
the socket, absolute canonical path, UID/GID 10001:10001, mode 0750. The application
web process and edge alone mount it; edge is read-only with supplementary group
10001 and the socket is mode 0660. No app FastCGI TCP listener or shared web/edge
IP network exists. The external data network is for the application services only.
The edge uses a separate bridge and the private host ingress binding; restrict its
outbound access at the staging host. Never recursively chown an existing directory
or share this directory with unrelated workloads. This is the rootful Linux host
contract: rootless/remapped UIDs, read-only socket connection and host port binding
must be separately qualified on the chosen engine, not assumed. Start one web
replica per dedicated socket path. Never remove an existing socket without verifying
that the old process is stopped and the directory and inode belong to this stack.

Export the non-secret deployment vars in the operator's isolated shell:
`STAGING_RUNTIME_IMAGE`, `STAGING_EDGE_IMAGE` (name@sha256:digest),
`STAGING_RUNTIME_ENV_FILE`, `STAGING_BIND_IP`, `STAGING_EDGE_CONFIG`,
`STAGING_TLS_DIR`, `STAGING_PRIVATE_SERVICE_NETWORK`, `STAGING_FPM_DIR`. Keep runtime secrets in that file,
not the deploy vars. Verify both images with the included read-only guard:

```sh
deploy/staging/bin/check-image-contract FULL_COMMIT_SHA deploy/staging/container/compose.yaml /private/new-artifact
```

Use `docker compose config --quiet`, never dump the resolved config. Check the actual
image with `php-fpm -t -y /etc/workspace/php-fpm.conf` and `nginx -t -c /etc/workspace/nginx.conf`
with the rendered mounts. The container entrypoint makes only per-container
framework/cache directories and checks locally; it never migrates or seeds. Config
and route caches may contain secrets, so per-container protected tmpfs is intentional.

After an approved backup, migration and smoke sequence below, and only with an
approved private staging host, start the exact compose candidate. A FPM socket
healthcheck is not proof of app health; check HTTPS /up and dependency canaries.
Mail and default workers are separate. The optional `scheduler` profile is off
during ordinary startup. After the exact candidate's `schedule:list` confirms only
approved work (personal task recurrence currently runs hourly), elect one scheduler
for this database and Redis namespace. For container staging only, start the
dedicated service with `docker compose --profile scheduler up -d scheduler`.
Its fixed name prevents scaling or duplicating it on the same Docker host; still
check for another host, native timer or operator scheduler on the same data.
Verify an eligible synthetic recurrence is scheduled, processed by the default
worker and not duplicated after restart. Do not start a personal-calendar worker
or enable any provider during this isolated rehearsal.

### Commerce queue (separate, disabled by default)

The ordinary isolated rehearsal keeps all commerce/provider switches disabled. Only after the exact reviewed release includes the transactional PostgreSQL checkout connection and the approved sandbox journey is ready, run the dedicated opt-in worker alongside the existing Redis default/mail workers. See [Commerce worker and activation checklist](../production/COMMERCE-READINESS.md). This does not change the staging guard, private networks, mail sink or scheduler restrictions.

## 4. Native Linux mode

Extract the same archive into a **new** root-owned read-only release directory
`/srv/workspace-staging/releases/FULL_COMMIT_SHA` after checksum verification, with
a private workspace account `workspace-staging`. Provision the tightly scoped
`workspace-access` group for the app and nginx socket access; the private media
directory must be app-only, never nginx-readable. The nginx account needs public
release/media read access only. Create writable per-release bootstrap/cache,
storage/framework/{cache/data,sessions,views}, and storage/logs, private to the app.
Create storage/app/private and storage/app/public links to the separately
provisioned persistent shared/private and shared/public directories, respectively;
create public/storage pointing only to storage/app/public. Verify path permissions
and symlinks with the real service identities before opening ingress.

The archive intentionally has restrictive owner-only modes. As part of provisioning a
new release, grant root-owned code group-read/traverse only to a dedicated
`workspace-code` group (app service user, **not** nginx); e.g. set group ownership to
root:workspace-code and `chmod -R g+rX,g-w,o-rwx` on the new release. The supplied
systemd units include that supplementary group. The socket group workspace-access is
separate from source access. Grant the nginx user explicit traverse-only ACLs on
release ancestors and read/traverse ACLs only on the new release's public tree and
the public media path. Never grant nginx the code group or private storage access.
Confirm with the actual service identities before activation: app can read artisan,
vendor/autoload.php and the manifest; nginx can read public assets but cannot read
artisan, vendor, .env or private media; neither can write immutable code. Provision
the new writable storage/cache paths with their respective least-privilege ownership
after applying read-only code modes. Do not run these ownership changes on existing
data or an unrelated host.

Install both check-runtime (as workspace-check-runtime) and workspace-check-effective.php in /usr/local/libexec, root-owned, with only the executable guard writable by root. Include both in the container build context.

Install verified PHP-FPM/CLI, nginx, PostgreSQL/Redis clients and PHP extensions with
the same lock/platform requirements. Review OS-specific executable paths in the unit
templates (FPM and PHP CLI may have versioned names); configure the private
/etc/workspace-staging/runtime.env and the provided FPM pool. Keep PHP worker
non-root, socket under /run/workspace-staging and no exposed FPM TCP listener.
Validate units with systemd-analyze verify, FPM with php-fpm -t, nginx with nginx -t.
Run config/route cache as app account with the effective private env and candidate
working directory before activation. Check guard again after caching. Protect all
caches and service environment; do not source an untrusted env file as shell code.

Use a controlled maintenance/stop/start window; after approved migrations and
compatible schema, atomically switch the current symlink to the new release on
the same filesystem. Run the web unit and two worker instances
workspace-staging-worker@default.service and @mail.service from the same release.
Verify replacement worker revision and grace on restart. Do not enable the
scheduler timer until schedule:list confirms reviewed tasks and one scheduler
owner is assigned. Review native service paths/ownership and actual limits first.

### Ledger statistics after restore or bulk import

Before reopening an approved restored database or completing a large ledger-data
import, keep application traffic and workers paused until the statistics check
and normal smoke checks pass. This applies to native and container distributions.
Fresh bulk-loaded PostgreSQL tables can choose costly plans until statistics exist.
Do not run analysis in application startup or each web request, or change global
planner/autovacuum settings to avoid the gate.

Use the dedicated maintenance/table-owner role with its owner-only libpq service,
verified independently against the approved server, certificate, database and
schema. Require `sslmode=verify-full`; do not use the application's runtime login,
a superuser, credentials on the command line or a copied production secret.
Substitute the approved values; do not use these placeholder names literally:

```sh
psql -X -v ON_ERROR_STOP=1 \
  -v expected_db=APPROVED_DB -v expected_owner=APPROVED_OWNER \
  -v app_schema=APPROVED_SCHEMA 'service=workspace-maintenance' \
  -f deploy/staging/bin/ledger-statistics.sql
```

The script checks the exact database, TLS connection and table owner, then runs
bounded PostgreSQL `ANALYZE` on the journal tables. It neither modifies ledger
records nor grants privileges. Require `workspace ledger statistics ready`.
If statistics publication is not yet visible, keep the target closed; use the
reported gate timestamp and a fresh verified owner connection to recheck both
tables' `last_analyze` within a bounded retry. Any other error also keeps the
target closed; investigate the approved database instead of bypassing the check.

Record elapsed maintenance time, the fresh statistics timestamps and a real
authorized ledger export including complete rows and a representative balance;
test the first request, not just a warmed one. Test denied or mixed-currency
paths in a disposable fixture. Observe ordinary PostgreSQL autoanalyze activity
and report tail latency through normal monitoring. A full-database recovery
statistics procedure is a separate approved operational step where required.

## 5. Approval-gated migration, verification and recovery (both modes)

1. Verify the private approved host, target identity, existing data, exact revision
   and CI, compatible migration list, previous artifact, and consistent PostgreSQL +
   media restore point. Record operator, date and rollback criteria. Do not migrate
   if any item is absent or different. No seeds, migrate:fresh or db:wipe.
2. Using the dedicated approved migration identity, run the candidate preflight,
   migrate:status, then only the approved additive/compatible
   migrate --force --no-interaction. Recheck migrate:status, media:doctor and
   db:index-audit. Return web/workers to restricted app identity.
3. Run the read-only smoke utility on the approved staging interface with the trusted
   CA: `WORKSPACE_STAGING_GUARD=staging-only deploy/staging/bin/smoke-http STAGING_DNS PRIVATE_IPV4 CA_FILE FULL_COMMIT_SHA`.
   It verifies fixed status codes without following redirects or dumping bodies;
   separately confirm actual release identity via manifest and image digest. Verify
   HTTPS/certificate, wrong Host and forged forwarded headers rejected,
   /up, public assets, protected private objects, real DB read and Redis cache
   roundtrip (using synthetic keys), queued test job and worker restart, scheduler
   list, invite-only registration, actual login and secure cookies, role/tenant
   denial, invitation/reset/verification using the private mail catcher, client
   grant/revocation, public EN/FR journeys; no real recipients. Check request/response
   and malformed token redaction at every layer, and no real external integration
   traffic. Observe operational counts for HTTP failures/latency, queue age/depth,
   failed jobs, memory/CPU, and alert responsibility. Establish sanitized logging
   before public use. Repeat exact same checks in both modes.
4. Restore a consistent encrypted PostgreSQL dump and both media stores (quiesced
   writes and workers) to a **different isolated** target, preserving access-restricted
   key escrow separately. Verify checksums/object versions, tenant access, private
   and public file contents, decryption with original key and wrong-key denial.
   Measure RPO/RTO; record actual elapsed time and reconcile queue/invite state.
5. Keep a previous compatible artifact and rollback procedure. If current schema
   is incompatible, retain write maintenance, use the approved forward-fix/recovery
   and reconcile writes instead of blindly rolling back code. Repeat smoke tests.
   Capture exact output, screenshots, revision and approval record.

No host or certificate was selected, no image digest assumed, no image build or
deployment attempted in this preparation. Static syntax checks do not prove a
running stack. M5 acceptance requires actual successful isolated rehearsals in both
modes and the outstanding SSR/realtime/logging/host gates handled explicitly.

Before container activation, prove that the mounted FastCGI socket is reachable
only by the intended edge and app identities, the edge can connect read-only, there
is no TCP 9000 listener reachable from the data network, and unrelated host/users
cannot access the directory. Verify private/persistent storage isolation, and never
expose FastCGI publicly.
