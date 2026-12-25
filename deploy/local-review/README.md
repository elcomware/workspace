# Elcomware laptop production-mode review

A separate local stack for **synthetic data and ordinary UI/workflow review**. It uses compiled
assets, production Laravel configuration and cached routes/views/config, PHP-FPM with OPcache,
Nginx with local HTTPS, PostgreSQL 18, authenticated Redis, private storage, the public SSR
renderer, separate default/mail workers and one scheduler. All build and runtime dependencies
run in containers; host Composer, PHP, Node and Vite are not used.

On Linux, in the repository checkout (Docker Engine, Compose v2, Git, Bash and OpenSSL):

```sh
bash deploy/local-review/review up --demo
```

First build downloads packages and images; subsequent same-revision starts reuse images and data.
The optional `--demo` seeds only the newly provisioned local review database with no users;
it never targets the development or production database. The demo fixture uses the repository's
existing local-only seeder, in a distinct one-off local environment. The web, workers and
scheduler run with APP_ENV=production, APP_DEBUG=false, invite-only admission and no Vite server.
Never enter actual client, employee or accounting records in this environment.

- Open https://localhost:8443. The self-signed certificate is for this local review only;
  `bash deploy/local-review/review cert` saves its public certificate for inspection.
  Do not install it as a general system trust root.
- Demo staff: `test@example.com`, password `password`; demo client:
  `client@lome-academy.example`, password `password`.
- Mailpit: http://localhost:18025. Messages persist in a dedicated named volume. No external SMTP relay.
- Optional DB manager: `bash deploy/local-review/review tools`, http://localhost:18080.
  Use the local review runtime role, not administrator credentials. Its randomly generated
  password is in the private launcher state; do not paste it into chat or GitHub.
- Status, including stopped services: `bash deploy/local-review/review status`.
- To apply a **review-profile-only repair** without changing application source or deleting data,
  stop the stack, check out the corrected revision, then run `bash deploy/local-review/review repair --demo`.
  This retains the original secrets and volumes and refuses application-source changes.
- Stop: `bash deploy/local-review/review stop` (preserves data).
- Logs: `bash deploy/local-review/review logs web` (operational logs only).

The fixed project name, private state and named volumes are distinct from Sail, and only
localhost HTTPS and review tools are published. No Docker socket is mounted in any service.
The launcher uses exact tracked source from HEAD, not the working tree or its .env, credential
files, local database, or generated build. Failed setup stops; no reset, destructive migration,
or automatic production publication. The first build should run from a reviewed green commit;
the OCI handoff commit remains pinned independently.

## Optional commerce queue (plumbing only)

Normal startup does **not** start the commerce worker, and this laptop profile explicitly disables all real checkout/payment, guest registration, provider, capture, download and generation activation. The local data network remains internal with no external provider egress. Do not introduce merchant credentials or change these flags for ordinary review.

Once the installed exact source contains the approved transactional PostgreSQL queue connection, the launcher can verify its configuration and start the **idle, isolated** worker without changing other services:

```sh
bash deploy/local-review/review commerce
bash deploy/local-review/review status
bash deploy/local-review/review commerce-restart
bash deploy/local-review/review status
bash deploy/local-review/review commerce-stop
```

The worker runs only the `commerce_checkout_database` connection / `commerce-checkout` queue. One attempt, timeout 90 seconds below the connection's fixed 120-second retry-after, 120-second stop grace, 384 MiB and 0.20 CPU cap; same read-only runtime identity and no published ports. Existing Redis default/mail workers and single scheduler remain unchanged. The launcher checks the **installed** cached config and refuses a release lacking the exact queue or with commerce/provider flags on. Its basic DB aggregate-count healthcheck is not proof of throughput. General `review stop` also stops the optional worker; profile-only repair checks it is stopped first.

### Synthetic checkout and delayed confirmation verification

The runtime image is production-mode, not a dev/test image. It contains no approved fake-provider runtime configuration, real merchant or standalone test fixture. Do **not** try to manufacture a payable buyer UI in the normal demo stack. Use the repository's synthetic PostgreSQL Pest gate in a separate disposable database and test process, not the review's persistent volumes, runtime role or existing local customer/demo data. The current checkout branch owns the actual fake provider tests: buyer start and queue transaction, bounded delayed confirmation/recheck, immutable verified capture and entitlement, no duplicate create/ledger/grant, current buyer download/generation. Run the exact integrated suite in CI or with the development test dependencies and an isolated scratch PostgreSQL database; prove a queued job survives process restart and confirm a fresh read cannot duplicate an already committed capture. Never replay an unknown create, insert a fake paid row, use `migrate:fresh` against the review database, or enter actual payment credentials. The laptop worker commands above only verify process/profile/restart readiness; they do not establish the entire synthetic payment journey.

**After the buyer checkout, reconciliation and delivery source is synchronized**, the focused synthetic gate is:

```sh
php vendor/bin/pest \
  tests/Feature/Workspace/Finance/BuyerCheckoutRequestTest.php \
  tests/Feature/Workspace/Finance/BuyerCheckoutStatusTest.php \
  tests/Feature/Workspace/Portal/CommerceBuyerPaymentTest.php \
  tests/Feature/Workspace/Finance/HostedCheckoutConfirmationTest.php \
  tests/Feature/Workspace/Finance/ProviderCaptureToEntitlementTest.php \
  tests/Feature/Workspace/Commerce/SignatureGenerationTest.php
```

Run this only on the development/test harness with **APP_ENV=testing** and a separately verified fresh disposable PostgreSQL database. Do not run it through the persistent review web container. If a named file is absent, that implementation has not been synchronized; stop rather than skipping the missing gate. For restart recovery, the separate scratch test run must prove persisted queued/observation identities, bounded retry, and one durable capture before treating any actual worker restart result as payment recovery. Keep the normal local review isolated and disabled.

See the candidate commerce readiness runbook in the production deployment directory when present in the exact synchronized source for the separate staging approval and activation gates. Real payment is not approved.

## Boundaries

This is production **mode**, not the OCI production profile or verified private staging deployment.
The local-only direct HTTPS listener uses a generated self-signed certificate, and the isolated
Docker data network uses local PostgreSQL/Redis without service TLS. The OCI deployment must
independently qualify verified TLS, digest-pinned native ARM64 images, tunnel ingress, actual
SMTP, role privileges, secrets management, backups, access controls and load. The official
production/staging guards and workflows are unchanged. Coolify is not necessary to launch
a Compose stack; do not add a public management panel or Docker-socket-exposed service here.
Do not launch this local profile on OCI or expose its loopback ports through a tunnel.

## Runtime preparation

The images create traversable configuration directories before copying files with `--chmod=644`.
They also create the empty module view directories that Git archives omit, so Laravel can cache
all registered view paths. Build checks run as the actual PHP and nginx users.

Public media directories use group 10001 so nginx can read published files from its read-only
volume. Startup reconciles only the public volume to directories 0750 and files 0640; private
storage keeps its restricted permissions and is never mounted into nginx. The local cached
configuration sets public-disk directory visibility explicitly. All application processes remain
non-root, with read-only root filesystems.

Mailpit and optional Adminer join a separate management bridge as well as the private data network.
Docker needs that bridge to activate their localhost port bindings. PostgreSQL and Redis stay on
the private data network with no host ports. Stopping or repairing never removes named volumes.
