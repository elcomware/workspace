# M5 · Isolated native-style staging rehearsal (exact pre-final release)

Actual verification on 23 Dec 2026, exact source archive commit 06b98112b6f3fafab6294c2c0d188230ada3124e, tree b6f4e1b953b202ab497a83e745de4c16bae594e5. Archive SHA256 74759cdbc8e2aeeb6df41fbebebb1c87ac063073c715bbedb6b88cb5b41a02b3, independently rechecked archive manifest with check-release-archive immediately before extraction. Archive size 95 MiB (ls -lh); no env or cached config in extracted copy. Exact immutable pre-final candidate; this is not a claim about later source or a real staged deployment.

## Scope and execution

Disposable /tmp directory, fresh isolated PG 17 on loopback TCP 55472, Redis TLS-only 56392, HTTPS nginx TCP 18443, PHP-FPM restricted loopback TCP 19084 and synthetic-only SMTP sink 2527. Verified all ports free and used fresh unique key/credentials and private lab CA with IP and test DNS SAN. Shell started env -i, no owner keys/credentials/real data or external services. PG unix_socket_directories='' and pg_ctl -k '' (no Unix socket created). No root, no container engine, no systemd, no change to actual host or repo. Dedicated workspace_staging DB and separate no-superuser/no-createdb/no-createrole stage_migrator and stage_app. New DB only, actual migrate --force and migrate:status, no migrate:fresh, no seeders, no real data. Migrator granted DML/table/sequence usage to restricted app identity after migration, no app schema-create grant. Synthetic user only via purpose-built script, no production demo seeding. Config+route cache in temp, private and public media paths in temp. App raw log channel staging-discard and nginx template safe request logging, no secret values in surfaced output. Full host logging/redaction audit not asserted.

First attempt reached all migration/worker/storage steps successfully, failed FPM syntax exit 78. Isolated non-secret validation proved FPM parser error 'empty value' when optional env[MAIL_USERNAME] assigned "". Second runner only omits empty optional FPM env entries; underlying config/route cache already verifies null/empty SMTP identity. Second complete run exit 0; no changes to source to make run succeed. Runner uses env-isolated local-only certs, app, worker, PHP-FPM and nginx. Temporary result directories and process pids cleaned on both attempts, verified no leftover the disposable rehearsal directories or listeners on 55472/56392/18443/19084/2527 afterward.

## Actual successful evidence, exact outputs

- PASS reserved loopback ports free.
- PASS release artifact 06b98112b6f3fafab6294c2c0d188230ada3124e 74759cdbc8e2aeeb6df41fbebebb1c87ac063073c715bbedb6b88cb5b41a02b3.
- PASS private archive extraction; no env/config cache.
- PASS PostgreSQL verify-full identity workspace_staging:stage_migrator:true.
- PASS PostgreSQL verify-full identity workspace_staging:stage_app:true.
- PASS authenticated TLS Redis PONG. Actual Laravel Predis cache and separate Redis queue worker ran via same configured trusted CA. No network external provider traffic.
- Effective staging configuration passed. No connection attempted. Eleven fixed production preflight labels PASS, including production+debug, exact canonical HTTPS DNS origin, app encryption key, explicit secure encrypted session settings, DB session revocation driver, closed public registration/org creation, direct topology, PG, Redis queue/cache, media separation and SMTP.
- PASS migration identity raw/effective guard and preflight.
- PASS migrations on new dedicated DB; no seeders, migrate:fresh or real data.
- PASS restricted runtime raw/effective guard after config and route cache. Exact production preflight PASS before and after caches, no secret printed.
- PASS app restricted PG identity/TLS, cache and private/public file canary; queued synthetic message.
- PASS separate Redis worker completed synthetic cache/mail canary.
- PASS SMTP loopback sink received synthetic message, no real email. Sink only accepts one reserved test recipient, no relay or body logging.
- PASS FPM config syntax (loopback diagnostic).
- PASS nginx template diagnostic syntax.
- HTTPS /up expected 200 got 200
- HTTPS /en/ expected 200 got 200
- HTTPS /fr/ expected 200 got 200
- HTTPS /login expected 200 got 200
- HTTPS /portal expected 200 got 200
- HTTPS /build/manifest.json expected 200 got 200
- HTTPS /register expected 404 got 404
- HTTPS /.env expected 403 got 403
- HTTPS /unexpected-synthetic-script.php expected 404 got 404
- HTTPS /storage/stage-public-canary.txt expected 200 got 200
- HTTPS /storage/stage-private-canary.txt expected 404 got 404
- PASS wrong host denied; private media unavailable through public path (wrong Host returned 421).
- POST registration 404 using CSRF cookie/header.
- Authenticated profile status 200 after actual synthetic user password sign-in via TLS to PHP-FPM; no real account.
- PASS synthetic login and private profile under real PHP-FPM+HTTPS.
- PASS disposable native-style lab; TCP FPM and nonstandard ports are diagnostic only, actual Unix socket/systemd/host not tested.
- REHEARSAL stage=done exit=0; temporary processes stopped.

## Remaining M5 acceptance

Actual native template mandates private Unix socket, native service user/ACL, systemd worker/scheduler service, stable app key escrow, trusted private host certificate, staging TLS ingress/ACLs. Sandbox does not permit actual Unix socket; diagnostic used loopback-only TCP FPM and nonstandard HTTPS TLS port, rendered temporary nginx template with paths and HTTP_HOST/SERVER_PORT adjusted to exact lab DNS origin. Therefore the exact smoke-http script (hardcoded port443) was not run; reproduced its fixed status checks via curl --resolve on port18443, TLS hostname/CA verification, wrong Host, no redirect, plus file and CSRF/live login checks. This verifies application readiness in a native-style lab, not actual infrastructure network policy, Unix socket boundary, systemd service management, permissions under distinct production users, container boot, real SMTP, scheduler supervision/recurrence, egress inspection, backup/restore, restart/rollback or production observability. No provider consent/configuration or host credentials. Do not report production-ready or fully accepted M5 until actual approved native and container staging rehearsal with these remaining tests. Further work should use final exact archive SHA after release changes.
