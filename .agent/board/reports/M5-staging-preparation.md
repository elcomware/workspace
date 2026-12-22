# M5 · Shared immutable staging release preparation

## Goal

Provide a reviewable common build contract and two deployment-mode templates that consume
the same checksummed release, rather than transform the development Sail stack into a
host. No real provisioning, installation or deployment is authorized by this slice.

## Files

- deploy/staging/bin/build-release: exact tracked revision in a clean disposable build,
  sanitized build environment, locked production dependencies, frontend/SSR artifact,
  checksum manifest, no mutable local source/runtime state.
- deploy/staging/bin/check-runtime and check-image-contract: fail-closed staging markers,
  dedicated PostgreSQL name/credentials and TLS contract, private Redis queue/cache
  namespaces, reviewed image digest and exact revision, private-only ingress, safe config
  inspection. The marker is not a substitute for verifying the actual isolated host.
- deploy/staging/container: approved digest base inputs, non-root FPM/edge services,
  private volumes/networks, separate mail/default workers, no exposed database ports.
- deploy/staging/native: dedicated non-root FPM, Unix socket, compatible release layout,
  supervised queue workers, disabled single scheduler template.
- deploy/staging/nginx.conf.template and README: direct HTTPS request context, reject
  unexpected host, protected uploads, sanitized access metadata, explicit prerequisites
  and rollback, restore, functional, security and load-test gates.

## Verification from this environment

Local application source inspected at 801cfc89903b3d256c68632b36f20a6731054473;
the templates take any exact green release SHA, subject to another candidate check.
No product source checkout edits or actual deployment were made. Initial template checks were followed by an isolated actual archive build and smoke rehearsal, described below.

| Check                                                                       | Observed result                                                                                                 |
| --------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| bash -n on all three scripts                                                | PASS                                                                                                            |
| sh -n on container entrypoint and runtime guard                             | PASS                                                                                                            |
| PyYAML 6.0.3 parse of Compose                                               | PASS: edge, mail, web, worker; backend/services; private_media/public_media                                     |
| Static Compose assertions                                                   | PASS: non-root, read-only runtime, no web/worker host ports, internal app and external private service networks |
| Unit/timer config parser                                                    | PASS: three app services non-root, ProtectSystem=strict, NoNewPrivileges=true; scheduler timer Persistent=false |
| Guard called with no runtime marker                                         | Exit 2: Staging-only marker missing.                                                                            |
| Image guard called with no digest inputs                                    | Exit 2: Image must be referenced by reviewed SHA256 digest.                                                     |
| Builder called with malformed SHA                                           | Exit 2: usage; no artifact output directory created                                                             |
| vp fmt --check for README and Compose                                       | All matched files use the correct format, exit 0                                                                |
| systemd-analyze verify                                                      | Exit 1: Failed to create directory '/run/systemd/': Read-only file system                                       |
| Actual image build, Compose, nginx -t, php-fpm -t                           | NOT RUN: Docker/nginx/php-fpm binaries absent, no approved image digests or host                                |
| Actual native/container TLS, browser, dependency/worker, recovery rehearsal | NOT RUN: preparation only; host approval and actual infrastructure required                                     |

Static parsing does not imply a runnable deployment. Whole repository CI remains required on
the eventual exact candidate.

## Questions and remaining gates

The current Inertia SSR server defaults to a wildcard 0.0.0.0 bind and may include page URLs
in render errors, while PHP's SSR configuration targets loopback. Templates explicitly leave
SSR/realtime off until the loopback-only/redaction/private-network contract is implemented
and verified in both modes. This is not a completed public-
marketing SSR or real-time staging gate.

The first synthetic staging mode intentionally disables raw app error logs rather than
claiming a redaction strategy that has not been verified. Open gate: operational sanitized
error channel, queue/HTTP monitoring, protected certificates, verified actual private DB and
Redis TLS, isolated SMTP sink, stable separately escrowed staging key, host-specific service
permissions, worker/scheduler, rollback and backup/media restore. No actual approved host
activation. Review the deployment checklist, preserve owner decisions and never seed or
wipe real records.

## Actual archive builder rehearsal (22 December)

The exact clean tracked source input was 9563015e2475a133ce1e4ae5ac7c790c1b8cca55, tree d8d51ea70cfb8c0d1d300e1b1d36bf4c92866021. The first guard correctly rejected an unreviewed tracked .npmrc; it contains only ignore-scripts=true, so allow precisely that policy during build and exclude it from packaging. The first clean-network retry failed DNS resolution for api.github.com. The explicit offline mode uses dedicated copies of the already downloaded locked Composer/npm caches, does not inherit credentials or network configuration, and fails if packages are missing.

Final actual archive build succeeded with PHP 8.4.28, locked production Composer/npm dependencies, production frontend and SSR bundle. Both lock hashes were unchanged. SHA256SUMS verified both release archive and manifest. The archive was about 94 MiB; SHA256 b350f598d22aa73b90679febe163f4c9d22483eaf765ee94ee32a618c5edefc0. No .env, auth.json, .npmrc, local SQLite DB, runtime storage or generated config cache was included. The archive excludes application test/agent files; dependencies may contain their own packaged tests.

Extracted into a separate temporary clean directory. Recreated isolated storage, used a new synthetic SQLite database and key with array mail and no external provider or SSR, migrated and route-cached. Laravel Framework 13.48.0; /up, /en/, /fr/, /login, /portal and /build/manifest.json each returned HTTP 200 using a loopback PHP test server. This proves that the archive can unpack and boot for a bounded test; it does NOT prove Nginx/FPM, Docker, actual private Redis/PostgreSQL TLS, queues, load, ingress, native systemd or rollback on a staging host. The candidate is not the final release revision; rebuild the final exact green SHA.

## Independent review corrections

The archive has intentionally owner-only modes (root numeric owner in the tar). The original image templates would have left nonroot users unable to read code/assets. Runtime extraction now grants root-owned code read/traverse to its application group with no group write or other access, and writable data directories are app-owned separately. Native units use a dedicated code group distinct from the nginx socket group; the runbook requires explicit public-only ACLs and effective identity checks. The edge image now extracts public assets in a separate build stage; the final edge image does not receive the full archive in a lower layer. Actual image inspection and effective service-user read/write checks remain required on approved infrastructure.

A third review correction avoids Laravel's special handling of the literal env
value "null" (which becomes PHP null). The explicit staging-discard channel uses
NullHandler and the runtime guard verifies the effective config, not only the
raw environment. This intentionally applies only to isolated staging until a
safe operational log channel is implemented.

The guard also now boots Laravel without making service connections and checks
effective application identity, database name/URL/host/port/credentials/TLS,
Redis URL/cache/queue namespaces, SMTP destination/credentials, and diagnostics
against explicitly supplied staging environment values. This prevents a stale
native config cache pointing to an unrelated target despite safe raw variables.
A disposable process passed both uncached and cached synthetic settings; separate
wrong cached database, Redis URL, SMTP host and logging channel were rejected
with exit 2 before any network access. The staging-discard NullHandler was also
verified with a unique synthetic marker, which was not persisted.

FPM currently listens on its internal container TCP port; before actual container
activation, verify backend-only reachability or use a protected shared Unix socket
and explicit network segmentation. The private external data network is not proof
that other service peers cannot reach FastCGI.
