# T14 · Portal invitations on the mail queue

## What I did

Portal grant-with-invite and resend no longer send mail inside the HTTP request on an asynchronous queue connection. SpaceInvitation is a queued notification on the named mail queue, scheduled after commit, with three tries and a 30-second backoff. It carries the grant and organisation IDs and rechecks the current recipient, tenant, revocation and expiry immediately before sending. Missing users are discarded. The UI says "Invitation queued." (English and French), rather than claiming delivery. Development's registered queue listener serves all four planned named queues.

## Checks

Red: the original notification did not implement ShouldQueue. Green: existing live portal lifecycle test proves grant and resend enqueue the correct notification, named queue, after-commit setting, active and wrong-recipient decisions, expiry and revocation. Full local Pest: 284 passed, 3,751 assertions, one skipped. TypeScript passed; 541 formatted files and 367 linted without warnings; PHPStan zero errors; Pint passed; module isolation zero references; token audit `TOTAL {}`. No frontend component changes.

## Screenshots and browser

Actual isolated PostgreSQL, Redis 8.0.2 mail queue, Chromium staff session and a local loopback SMTP catcher on a dedicated port. Real staff resend action displayed the queued toast. Worker off: one queued job, zero emails. Worker on: one email to the synthetic example-domain client in the local catcher. Queued invitation revoked before worker: zero additional emails. Queued invitation expired before worker: zero additional emails. Direct notification scheduled inside a transaction then rolled back: no queued job and no mail. No external email was sent.

## Self-review

Notification eligibility is rechecked using current database grant, not a cached or preloaded model. Existing access grant and revoke permissions are unchanged. Queue name and after-commit scheduling explicitly set. UI distinguishes scheduling from delivery; actual SMTP delivery is asynchronous in production with Redis or another async driver. SMTP is at-least-once: a crash after provider acceptance but before acknowledgement can cause a retry duplicate. Repeated invites are informational, not financial or access-changing operations; no exact-once mail guarantee is claimed.

## Data

Only disposable PostgreSQL, dedicated Redis, local SMTP and synthetic users. No production credentials, real recipient messages or existing records touched.

## Speed

The actual HTTP resend completed before a worker ran; network email delivery moved out of the request. No production latency claim.

## Production worker

For a Redis-backed production installation, supervise a long-running worker via systemd or Supervisor, under the application service account and working directory:

`php artisan queue:work redis --queue=mail,default,exports,imports --tries=3`

Set appropriate service restart policy, logs/monitoring, and Redis connection settings for that deployment; run `php artisan queue:restart` after code deploys. Confirm the mail provider separately in staging. For development, `php artisan dev list` shows `queue:listen --queue=mail,default,exports,imports --tries=3 --timeout=0`. No production service was installed or configured.

## Questions and gaps

Further queue work includes exports/imports, media processing and any other blocking operations, plus actual hosting-specific worker supervision, retry monitoring and production mail-provider rehearsal. Do not treat this scoped invitation queue as full T14 completion.
