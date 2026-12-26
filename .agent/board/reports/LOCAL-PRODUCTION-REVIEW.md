## What I did

Completed the actual Linux Docker rehearsal on `dot/local-production-review`, preserving the existing local review state. The stack builds and runs production browser/SSR assets, nginx, PHP-FPM, cached Laravel configuration/routes/views, PostgreSQL 18, authenticated Redis, separate default/mail queue workers, the scheduler and persistent Mailpit. No host PHP, Composer, Node or Vite was used. No application module, workflow or lockfile changed.

1. Diagnosed the original non-root check individually. `/app/artisan`, `/app/vendor/autoload.php` and `/app/public/index.php` were readable. `/etc/workspace` was `drw-r--r--` (0644), preventing UID 10001 from traversing to `php-fpm.conf`. The image now creates configuration directories with 0755 before `COPY --chmod=644`; nginx receives the same correction. Non-root build checks remain and name failures.
2. Created each module's registered, empty `resources/views` directory in the image. Git archives omit these directories; Laravel's actual `view:cache` previously failed on Access before migrations could run.
3. Fixed actual browser media 404s. Published files existed, but their parent directories were 0700. The profile configures public-disk directory visibility, uses a group-compatible process umask and reconciles only the public volume to directories 0750/files 0640 at startup. nginx retains its own UID, supplementary group 10001 and read-only public-volume mount. Private storage is untouched and never mounted into nginx.
4. Fixed Mailpit's configured-but-inactive localhost port on an internal-only Docker network. Mailpit and optional Adminer now also use a management bridge; their published endpoints remain bound to 127.0.0.1. PostgreSQL and Redis have no host ports. Mailpit uses a dedicated persistent SQLite volume with version checks disabled. Its existing synthetic message was exported and restored before verifying restart persistence.
5. Set SSR's stop signal to SIGTERM. It inherited PHP-FPM's SIGQUIT and had exited 131 during the earlier stop; its Node supervisor handles SIGTERM. The complete subsequent stop recorded exit 0 for all nine services.
6. Made `review status` include stopped containers and kept profile/report changes out of the dependency/asset cache layer. Revision labels still identify exact committed images.

## Checks

All application checks ran against the whole repository in disposable Docker containers. Full output excerpts and the real media audit are in [`checks.txt`](../../../deploy/local-review/evidence/checks.txt).

| Check                    | Command                                                                               | Real final output                                                                                                                                              |
| ------------------------ | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Full Pest suite          | `vendor/bin/pest --parallel --processes=2 --colors=never`                             | `Tests: 24 skipped, 799 passed (18818 assertions)`; `Duration: 259.38s`                                                                                        |
| TypeScript               | `npx tsc --noEmit`                                                                    | `TypeScript: exit 0`                                                                                                                                           |
| PHPStan                  | `vendor/bin/phpstan analyse --memory-limit=2G --no-progress`                          | `[OK] No errors`                                                                                                                                               |
| Pint                     | `vendor/bin/pint --test`                                                              | `PASS ... 1782 files`                                                                                                                                          |
| Frontend formatting/lint | `npx vp check`                                                                        | `All 1065 files are correctly formatted`; `Found no warnings or lint errors in 477 files`                                                                      |
| Module isolation         | `php scripts/agent/xmod.php`                                                          | `0 refs`                                                                                                                                                       |
| Design tokens            | `python3 scripts/agent/tokenize.py`                                                   | `TOTAL {} dry run`                                                                                                                                             |
| Media                    | `php artisan media:doctor` in the real web container                                  | `Media storage is healthy.`; zero missing files, broken public links or private-space public leaks                                                             |
| Installation and seed    | Actual Compose migrate/demo services on the initially empty dedicated review database | All 159 migrations completed; module seeders completed; later starts: `Nothing to migrate.` and `Review database already has users; no demo writes performed.` |
| Development database     | No commands against `elcomware`                                                       | Deliberately untouched; no application migrations were added                                                                                                   |
| PostgreSQL index audit   | `php artisan db:index-audit`                                                          | `Missing foreign-key indexes: 0`                                                                                                                               |
| Actual images and caches | `bash deploy/local-review/review repair --demo`                                       | Both images built; configuration, routes and Blade templates cached successfully; all nine services started                                                    |
| SSR                      | `php artisan inertia:check-ssr` and Chromium with JavaScript disabled                 | `Inertia SSR server is running.`; French H1 rendered without JavaScript                                                                                        |
| Workers                  | Synthetic closures dispatched to real Redis `default` and `mail` queues               | Both current-image workers processed their jobs; Mailpit received the message; failed jobs: 0                                                                  |
| Scheduler                | `schedule:list` and actual scheduler logs                                             | `personal-todos:materialize` registered; `No scheduled commands are ready to run.`                                                                             |
| Browser                  | Containerized Chromium 160 / Playwright 1.66                                          | `ACCEPTANCE PASSED`; `UNEXPECTED_ERRORS []`; all 15 captured views have horizontal overflow 0                                                                  |
| Full stop/start          | `review stop`, inspect stopped containers, `review up --demo`                         | All nine exited 0 and restarted; database counts, media hashes, message IDs, volumes, original secrets and certificate matched                                 |

The first full test run had one missing reference SVG because the disposable runtime image intentionally omits `docs/`. The corrected test environment exposed the original archive's reference files read-only and reran the whole suite successfully. Nothing was built, installed or edited inside `docs/`.

## Screenshots

Open the [real screenshot gallery](../../../deploy/local-review/evidence/index.html). The checked-in [acceptance record](../../../deploy/local-review/evidence/acceptance.json) records exact URLs, languages, overflow checks and expected protocol events. No session cookies or generated credentials are included.

- English and French public home pages, including a separate JavaScript-disabled French SSR capture.
- Staff sign-in, dashboard, actual navigation to Delivery and Finance, English/French Finance, Finance dark mode and Finance at 390 px.
- Client sign-in, shared-project dashboard, actual project navigation, Files, Messages and Invoices through the Help & billing menu.
- Mailpit showing synthetic mail delivered by the real queue worker.

Inertia intentionally returns HTTP 409 with `X-Inertia-Location` after sign-in. Chromium logs that protocol redirect as a resource conflict. JavaScript-disabled SSR testing also intentionally blocks module scripts. These are recorded separately; there were no unexpected HTTP failures, JavaScript errors or broken visible images in the completed acceptance run.

## Self-review against the guide

This change adds no application UI or business logic. Existing shared components, language handling and screen layouts remain intact. Every committed screenshot was inspected. Both public languages and the actual staff language control were exercised; the 390 px Finance view has no horizontal overflow. Existing user-entered/demo prose remains in its original language.

## Data

Only `workspace_local_review` was migrated and seeded. The originally empty database now has 159 applied migrations, 4 users, 3 staff memberships, 1 organisation, 2 projects, 1 client portal grant, 5 invoices, 21 journal entries, 138 media items, 3 employees, 4 deliverables and 1 support ticket. Client access was verified through sign-in and the actual shared project, files, messages and invoices, not merely by counting users.

The application connects as `review_app`, with no superuser, database-creation or role-creation rights; it has table DML privileges and cannot create objects in the public schema. The dedicated `review_migrator` is the local PostgreSQL bootstrap/admin identity and is used only for setup. No destructive migration, database reset, volume removal, credential rotation or certificate replacement was performed. The development database and its containers were left intact.

A full stop/start compared database counts, hashes of every private/public media file, exact Mailpit message IDs, named-volume membership, the original secret-file fingerprint and the original certificate fingerprint. All matched. Redis verification markers survived and failed jobs remained at zero. Existing local Mailpit messages are now persistent.

## Speed

No application queries or indexes changed. The actual PostgreSQL audit found zero missing foreign-key indexes. Browser and SSR assets are compiled in Docker; Laravel configuration/routes/views are cached; OPcache remains enabled. Queue work and mail run in separate real Redis workers. Public SSR is a separate supervised Node process sharing the PHP container's network namespace. Profile-only repairs reuse dependency and frontend build layers.

## Questions and gaps

- This remains a localhost synthetic-data rehearsal with the existing self-signed certificate. Chromium acceptance used a local test context that permits that certificate; no system trust root was installed. The native browser connector was unavailable, so all actual browser tests and screenshots used Chromium inside Docker.
- The suite reports 24 skipped tests; they are not claimed as executed. PostgreSQL migration, seed, role and index checks were independently exercised against the real review database.
- Optional Adminer remains disabled. Its endpoint is localhost-only when explicitly started; it was not needed for acceptance.
- No production deployment, public exposure, DNS change, external SMTP or production secret change occurred. The existing OCI/staging qualification boundaries remain unchanged.
