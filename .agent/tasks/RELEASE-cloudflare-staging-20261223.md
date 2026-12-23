# Cloudflare-compatible staging and production preparation

This extends M5/M6; it does not change their acceptance criteria. Current direct ingress works in a disposable local native-style rehearsal only. Do not treat this plan as a configured domain, provider integration or deploy approval.

## Scope

Use Cloudflare for DNS, TLS edge, optional outbound Tunnel and deliberately limited caching, with the existing Laravel/PostgreSQL/Redis stack hosted on Linux. Keep the existing native and container release methods. Preserve any other workloads on the host. Stage with isolated synthetic data, invite-only app accounts, and a private SMTP sink. Production data, provider keys, DNS changes, external mail and expenditure require separate operator approval.

## CF1 — explicit ingress trust

- Preserve the default direct preflight contract. Add a separately tested Cloudflare Tunnel mode; do not relabel a proxy as direct. Reject missing/mismatched canonical HTTPS origin, unsupported topology, wildcard proxy trust and stale effective configuration. An offline command cannot certify a live tunnel.
- Separate environment-specific connector and origin. Outbound connector only; closed public origin, PostgreSQL and Redis ports. Exact hostname and origin TLS certificate verification, no TLS bypass. Dedicated connector credentials outside release artifacts and logs.
- Validate peer boundary before accepting client IP. Ignore spoofable Forwarded and X-Forwarded headers, reject incorrect Host, and accept CF-Connecting-IP only from a verified isolated connector, with address validation. Prove login/recovery throttles distinguish independent real clients; do not merely trust a forwarded header or share one global limit.
- Staging behind Cloudflare Access with explicit testers and MFA; validate Access claims or enforce authenticated private connector isolation, preferably both. Independent Laravel authentication, tenant and record authorization remain required. No shared access bypass. Separate origin/cookie names for stage and production.
- Full (strict) proxy with firewall-restricted Cloudflare ingress, authenticated origin pulls where applicable, and verified certificates is a separate fallback, not a default. Never Flexible or unrestricted origin ingress.
- Gates: runtime config syntax, TLS/hostname, outside-origin rejection, forged header negative cases, two independent network identities, valid/invalid CSRF, secure cookies and session revocation, never token values in logs.

## CF2 — cache and edge behavior

Bypass application HTML, auth, staff/client views, callbacks, previews, private files and exports. Cache only fingerprinted build assets initially; never cache cookie-bearing, authenticated, private/no-store or Set-Cookie responses. Keep automatic script rewrites disabled unless verified. Public media cache requires explicit publish/revoke/purge contract. Measure actual edge upload/body/time limits against supported workflows.

Gates: real edge requests as owner, client and outsider; no mixed private cache, revoked media inaccessible, redirect/cookie/locale correctness, mobile load and fresh upload checks.

## CF3 — native and container service

Deploy an exact immutable release archive/checksum. Separate PostgreSQL migrator and restricted runtime login; TLS-validated database and Redis; persistent private/public media; supervised queue workers; no public management interfaces. Native uses local FPM Unix socket and private connector. Container connector gets ingress-only network, not DB/Redis or Docker socket. Preserve existing unrelated services; read-only capacity and port inventory before selecting host. Establish target capacity and performance with representative measured workload, not a generic cloud claim.

Gates: actual native service identities/socket/systemd test and container image/network/volume test, HTTPS and restart/rollback, worker canary and queue age, security patch and expiry alerts, isolated stage access with representative synthetic tenant.

## CF4 — offsite backups before object-storage migration

Keep local private/public application disks. Independent private object store backup service; a consistent database/media snapshot, authenticated client-side encryption, segregated backup/restoration credentials and separate app-key escrow. Define approved retention, immutable or secondary offline copy, cost cap and measured RPO/RTO. No public bucket or credentials in source. Restore to isolated fresh database/media with integrations/mail disabled; confirm exact release, key continuity, organization/access isolation, finance export and byte hashes. Never blindly replay external-send jobs.

An application S3/R2 storage adapter is a **later separate slice**: explicitly versioned disk resolution, preserve historical IDs/keys, access-controlled reads, reversible migration with hash inventory, replace/revoke/purge/rollback tests. Do not flip the current disk setting without implementation and review.

## CF5 — transactional email and go-live

Staging retains a synthetic mail sink. Production SMTP provider, verified sender and DNS SPF/DKIM/DMARC, validated TLS, queue supervision and bounce monitoring require owner approval and an actual approved canary. Password reputation provider connectivity and outage behavior, queue retry policy and no token logging remain gates.

After the actual host/edge/restore/security and final performance checks, present a separate production-launch review. Use invite-only real accounts and owner-configured financial/business settings; no production demo seed, fresh migration reset, real data import or external send without approval. Roll back only to a schema-compatible known release.

## Acceptance order

1. Review domain ownership, target host, available capacity, renewal and cost, without sharing account secrets.
2. Implement CF1/CF2 in individually reviewed branches with tests and exact green CI.
3. Rehearse both deployment modes, then actual selected host/edge under synthetic staging scope.
4. Verify independent backup/restore and measured workload, record unresolved gates.
5. Obtain explicit production launch approval only after all release acceptance criteria are evidenced.

No registrar, DNS, cloud, application provider or production infrastructure has been modified by this planning document.
