## What I did

Added the isolated laptop-only one-command Docker review under `deploy/local-review/`. It packages locked Composer/Node dependencies and browser/SSR assets in Docker, uses PostgreSQL 18 with a separate application/migration identity, Redis authentication, local HTTPS and an internal data network, PHP-FPM, OPcache, separate queue workers, scheduler, SSR and Mailpit. Adminer is an optional loopback-only tool; no Docker socket is mounted.

The existing production/staging guard, deployment profile, workflow and lockfiles are unchanged. The launcher takes tracked source only from the exact commit, preserves separate volumes and generated local secrets, rejects remote Docker contexts and defaults to non-destructive startup. Its opt-in local-only fixture is not a production seeder.

## Checks

| Check                                  | Command                                                                               | Real final output line                                                                                                                                          |
| -------------------------------------- | ------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Launcher syntax                        | `bash -n deploy/local-review/review`                                                  | Exit 0                                                                                                                                                          |
| Entry and PostgreSQL init syntax       | `sh -n deploy/local-review/runtime-entry; sh -n deploy/local-review/postgres-init.sh` | Exit 0                                                                                                                                                          |
| YAML structure                         | PyYAML parse and assertions                                                           | Local YAML contract passed: 13 services, private data network, 3 loopback-only endpoints, separate migration identity, local-only demo, production web and SSR. |
| Docker build and actual service health | Docker Compose                                                                        | Not tried: Docker engine/CLI unavailable in this environment.                                                                                                   |
| Mock launcher                          | Fake local Docker CLI; exact Git archive                                              | Mock-launcher flow passed: exact tracked source, private env permissions, expected container ordering, no volume deletion.                                      |
| Full application checks                | Existing GitHub PR checks                                                             | First run 51433311592: formatting issues in two new files; corrected and awaiting rerun.                                                                        |

## Screenshots

None; no UI files changed. Actual laptop browser acceptance is pending.

## Self-review against the guide

No new UI, language, or screen patterns. Local review profile is deliberately distinct from production and actual staging.

## Data

No migrations or business seeders changed. No commands were run against `elcomware` or any real database. A new Compose project uses `workspace_local_review` and its own volumes; the optional fixture only seeds an empty local review database.

## Speed

No database/query changes. The runtime builds production assets, enables OPcache, caches Laravel configuration/routes/views, and uses Redis and separate queue/SSR workers.

## Questions and gaps

Local Compose build, actual TLS/port binding, fresh PostgreSQL migration and synthetic fixture, SSR and all workflows must be verified on a laptop with a Docker engine. Docker image tags and local-only service transport are not a qualified OCI release; keep the exact separate production/staging guards and ARM host acceptance. No provider calls or public cutover authorised.

## 23 December laptop rehearsal and permission repair

The exact previous revision d69d09dfb14238ad467284159f811e0368ca7cb2 passed hosted CI 51437008069. Frankline's Linux terminal built both container images and started PostgreSQL, Redis and Mailpit, but stopped before migration with `Could not open input file: artisan`. Inspection of his actual image confirmed UID 10001 could not read the root-owned file (mode 700). Reproducing archive extraction with umask 077 independently confirmed the cause.

The repair preserves tracked archive modes inside private state, checks runtime and edge file readability as the actual non-root users during image builds, and provides a profile-only repair path preserving the original data and secrets. The PostgreSQL bootstrap is repeatable for the dedicated local database and does not rotate credentials. Bash and shell syntax checks passed; a fake Docker launcher confirmed executable mode 755, original secrets retained, rejection of application changes and running application containers, and no volume deletion. Actual repaired container startup and browser review remain pending.
