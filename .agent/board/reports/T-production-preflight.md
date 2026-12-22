## What I did

Added a read-only local preflight for effective Workspace production settings. It makes no network
calls, prints no configuration values, and does not approve or perform a deployment.

- `app/Console/Commands/ProductionPreflight.php`: checks production/debug, exact HTTPS origin, key
  validity, session flags, both invite-only policy flags, direct topology declaration, PostgreSQL, Redis,
  media disks and SMTP settings.
- `tests/Feature/Workspace/ProductionPreflightTest.php`: synthetic fail/pass, individually open admission flags, noncanonical origins
  (including shorthand IP and reserved localhost), allowed explicit nondefault port, and secret-output checks.
- `DEPLOYMENT.md`: distinguishes development Sail from production; documents ingress, bearer-route
  redaction (including token-free acceptance and sign-in/2FA request capture), configured Redis queue,
  scheduler, approved-target migration sequence, promotion/artifact rollback and restore gates.

## Checks

| Check                              | Command                                                                                                                                                                            | Real final output line                                                                     |
| ---------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| Focused Pest                       | `php artisan test --compact tests/Feature/Workspace/ProductionPreflightTest.php`                                                                                                   | `{"tool":"pest","result":"passed","tests":2,"passed":2,"assertions":28,"duration_ms":196}` |
| Scoped PHPStan                     | `vendor/bin/phpstan analyse --no-progress --memory-limit=512M --error-format=raw app/Console/Commands/ProductionPreflight.php tests/Feature/Workspace/ProductionPreflightTest.php` | `{"tool":"phpstan","result":"passed","errors":0}`                                          |
| Scoped Pint                        | `vendor/bin/pint --test app/Console/Commands/ProductionPreflight.php tests/Feature/Workspace/ProductionPreflightTest.php`                                                          | `{"tool":"pint","result":"passed"}`                                                        |
| Scoped PHP syntax                  | `php -l` on each changed PHP file                                                                                                                                                  | `No syntax errors detected in tests/Feature/Workspace/ProductionPreflightTest.php`         |
| Isolated Redis cache and dispatch  | Local loopback Redis and synthetic Predis probe                                                                                                                                    | `Predis cache round trip + Redis dispatch: pass`                                           |
| Isolated Redis worker              | `php artisan queue:work redis --queue=ops_smoke --once --sleep=0 --tries=1 --timeout=15 --no-interaction`                                                                          | `isolated worker completed`                                                                |
| Isolated scheduler                 | `php artisan schedule:list`; `php artisan schedule:run`                                                                                                                            | `No scheduled tasks have been defined.`; `No scheduled commands are ready to run.`         |
| Full repository and database gates | Parallel Pest, TSC, full PHPStan/Pint, module boundary audit, media doctor, fresh install, migration and index audit                                                               | Not run for this slice; no database/code migration changes.                                |
| Frontend consistency               | VP/token checks                                                                                                                                                                    | Not applicable: no frontend files.                                                         |

## Screenshots

None; CLI and deployment documentation only.

## Self-review against the guide

No screen or tokens changed. CLI output uses fixed labels and clearly separates effective config
results from checks requiring a real host.

## Data

No migrations, seeders or owner database activity. The Redis rehearsal used a disposable loopback
server, SQLite in memory and an array mailer; no SMTP, external service calls or production secrets.

## Speed

No indexes, application requests, runtime configuration changes or new scheduled/queued workloads.
The disposable probe exercised one Redis cache round trip and one worker job.

## Questions and gaps

No deployment performed. Verify actual HTTPS/canonical origin and Secure cookies; explicit trusted
ingress or a true direct topology; cached config/routes, liveness and closed registration;
PostgreSQL/Redis connectivity and access, supervised queues and real SMTP; durable private/public
media and a timed restore with the original key. Verify bearer-log redaction at each request capture
layer and successful password-reputation responses; the current provider fails open on outage and
this change does not alter that policy. Scheduler supervision applies only when tasks are added.
