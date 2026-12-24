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
