# M5 — Staging archive and FastCGI boundary

## What I did

Hardened the existing container templates: web and workers use the private data network, edge a separate bridge; FastCGI is exposed only through the dedicated existing 0750 host directory with a 0660 Unix socket, mounted only by the app web service and read-only by edge with the designated supplemental GID. No FastCGI TCP listener or worker socket mount. Explicit rootful Linux UID/GID contract; no implicit host directory creation, ownership change, or remote Docker context.

Both image builds verify the same supplied archive SHA256 before extraction and label the archive revision. The read-only guard verifies both image labels against the actual verified release artifact and exact commit; it never pulls or runs images. Added strict archive verification allowing exactly the two expected checksum entries and a private scoped HTTPS status smoke helper. Smoke refuses public address, numeric host, redirects/insecure TLS and inherited TLS key-log/CA configuration. Runbook describes actual host qualification, scheduler ownership and separate acceptance.

## Checks

- Red: missing archive/smoke tools and old shared network. Green **3 tests / 33 assertions**: tampered archive/manifest/revision, extra checksum path/symlink, explicit private IP, expected curl flags/status via test stub, Compose YAML/socket topology, both Dockerfile checksum contracts.
- Bash syntax and Pint/VP formatting checked. Independent security/source review approved static scope.
- Extracted signed Debian Trixie PHP-FPM 8.4.27, nginx 1.26.3 and Redis 8.0.2 into the disposable runtime, not the host system. Actual rendered FPM -t and nginx -t succeeded.
- Actual native Unix listener **blocked** in this execution environment: after shortening the temporary socket path, FPM reports exactly "failed to create new listening socket: socket(): Operation not permitted (1)". No container engine or daemon socket available. Did not bypass or claim a running native or container staging candidate.

## Screenshots

Not applicable to a static deployment contract. No staging app boot claimed.

## Self-review against guide

No real secret, service modification, production deploy, outbound provider or container/image pull. Private bind and archive guard complement, not replace, actual identity and network qualification. Image labels are consistency checks, not a provenance signature.

## Data and speed

No application code, DB schema or runtime cache change. The smoke tool has bounded connect/time limits and checks status without response bodies.

## Questions and gaps

Actual approved private host must prove exact immutable image and native archive, distinct app/edge UID/GID socket access, TLS and egress, secure auth, media privacy, real DB/Redis/queues, scheduler, rollback and restore. Review encrypted data/key recovery and sanitized observability. Current sandbox denies the Unix socket syscall; container engine cannot be tested here. Production readiness remains open.

