# Production profile | Elcomware

This is a source-reviewed **candidate, not an approved or runnable production deployment**. The current interim site stays live. The production runtime guard delegates to the application-side qualified normalized tunnel contract and preflight. The public SSR sidecar has no application secret env file, shares the web network namespace, and runs through the fixed diagnostic-suppressing supervisor. Actual private connector qualification, host process isolation and ARM staging acceptance remain outstanding. Never weaken the staging guard or bypass these release gates.

## Separate stacks

| Boundary        | Production                                                                            | Staging                                   |
| --------------- | ------------------------------------------------------------------------------------- | ----------------------------------------- |
| Compose project | workspace-production                                                                  | workspace-staging                         |
| Public address  | elcomware.com                                                                         | staging.elcomware.com (private, noindex)  |
| PostgreSQL      | Dedicated PostgreSQL 18 service, workspace_production database                        | Independent staging service/database      |
| Redis           | Independent authenticated TLS service; workspace-production: cache and Redis prefixes | Separate staging service/prefixes         |
| Media/logs      | Production-only private and public media and operations log volumes                   | Separate staging volumes and sink         |
| Email           | Approved real SMTP relay                                                              | Private test sink, external sends blocked |
| Ingress         | Private connector network to Nginx only; no published host ports                      | Independent approved private ingress      |
| Identity        | Separate least-privilege runtime and migration roles, separate secrets                | Staging-only identities and secrets       |

The data and egress networks are operator-provisioned, private and distinct from the connector network. Nginx can use the restricted private FastCGI socket and read only public file storage. The edge image uses the public-only extraction recipe in `deploy/staging/container/Dockerfile.edge` with the same checksum-verified release archive. The runtime image includes the reviewed matching Node runtime for supervised SSR, and is built using this directory's Dockerfile, PHP-FPM config and entrypoint, and the production bin/check-runtime and workspace-check-effective.php guards. Both use approved digest-pinned ARM64 bases and immutable archive revision. No data or edge service publishes an incoming host port.

## Initial host budget

The server is provisioned with one ARM CPU and approximately 6 GB RAM. The profile's **candidate limits**, not measured capacity, are web 768 MiB, default worker 384 MiB, mail 256 MiB, scheduler 192 MiB, edge 96 MiB and SSR 320 MiB (2,016 MiB total). Reserve a further 1,024 MiB for production PostgreSQL 18, 256 MiB for Redis, 128 MiB for the connector; total 3,424 MiB. Allow at most approximately 1,200 MiB for an idle small staging stack and reserve at least 1,000 MiB for the host and headroom. The independent opt-in commerce worker adds up to 384 MiB (runtime total 2,400 MiB; host services total 3,808 MiB) and 0.20 CPU. Suspend the idle staging stack before enabling the production commerce worker unless a measured host capacity review preserves headroom; do not enable both commerce workers concurrently on this small host by default. See [Commerce readiness](COMMERCE-READINESS.md). Validate actual available memory, PostgreSQL workload, PHP per-child memory, upload/render jobs and shared CPU with measured rehearsal. Suspend staging if necessary; do not increase resource caps or claim capacity without host-specific evidence.

The PostgreSQL data and Redis services are separate operator provisioned resources, not launched by this application compose. Before the first migration, independently verify PostgreSQL 18, actual database identity, verified TLS CA and hostname, network separation, privileges, backup and restore. The migration role is absent from the regular runtime secret file; only its distinct role name is needed for the runtime guard. Redis must be private, authenticated and TLS-verified. Real SMTP, queue supervision and credential-safe operational monitoring require separate host rehearsal. No passwords, keys, certificates or tunnel credentials belong in GitHub.

## Required environment variable names

The normal runtime's additional profile contract uses the following names only:

- WORKSPACE_PRODUCTION_GUARD, WORKSPACE_INGRESS_TOPOLOGY, WORKSPACE_TUNNEL_TRANSPORT, WORKSPACE_MIGRATION_DB_USERNAME, WORKSPACE_PUBLIC_APEX_REDIRECT
- APP_ENV, APP_DEBUG, APP_URL, APP_NAME, APP_KEY, VITE_APP_NAME
- DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD, DB_SSLMODE, DB_URL
- REDIS_CLIENT, REDIS_URL, REDIS_PREFIX, CACHE_STORE, CACHE_PREFIX, QUEUE_CONNECTION, REDIS_QUEUE, REDIS_QUEUE_RETRY_AFTER
- SESSION_DRIVER, SESSION_SECURE_COOKIE, SESSION_HTTP_ONLY, SESSION_SAME_SITE, SESSION_ENCRYPT, SESSION_DOMAIN, SESSION_PATH, SESSION_COOKIE
- MAIL_MAILER, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, MAIL_FROM_NAME, MAIL_SCHEME, MAIL_URL
- LOG_CHANNEL, BROADCAST_CONNECTION, INERTIA_SSR_ENABLED, WORKSPACE_GOOGLE_CALENDAR_ENABLED, WORKSPACE_HUBSPOT_COMPANY_PREVIEW_ENABLED, GITHUB_CI_ENABLED, GITHUB_CI_BINDINGS

Compose operator inputs: PRODUCTION_RUNTIME_IMAGE, PRODUCTION_RUNTIME_ENV_FILE, PRODUCTION_EDGE_IMAGE, PRODUCTION_EDGE_CONFIG, PRODUCTION_TLS_DIR, PRODUCTION_FPM_DIR, PRODUCTION_PRIVATE_SERVICE_NETWORK, PRODUCTION_CONNECTOR_NETWORK, PRODUCTION_EGRESS_NETWORK. Build inputs: PHP_RUNTIME_IMAGE, NGINX_RUNTIME_IMAGE, SOURCE_SHA, RELEASE_SHA256. Do not reuse staging values or credentials.

## Release gate

Before attempting real startup, qualify L02 ingress and L05 public SSR process boundaries on the approved host. Confirm actual loopback-only rendering, no application credentials in the SSR process, generic-only diagnostic output and healthy edge admission. The approved connector address and Nginx normalisation policy are separate operator-specific configuration: no trust in arbitrary request headers, no direct public listener. Confirm exact host, private network isolation and positive regular application workflows on the disposable approved staging target. Review effective runtime config and image architecture; then perform the actual ARM build and artifact checksum, schema compatibility, first owner, release, backup/restore and rollback rehearsal. The current profile has no actual Docker/ARM runtime acceptance and certifies neither host nor deployment.
