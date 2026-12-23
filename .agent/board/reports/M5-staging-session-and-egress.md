# M5 · Staging session and outbound safeguards

## What I did

Require the intended database session store for real active-session controls, retain Redis for cache/queue, reject incorrect effective staging session connection/table, nonlocal storage and any enabled or configured outbound provider integration, and document the scheduler requirement and session-token log redaction. No actual deployment or provider configuration performed.

## Checks

- Previous local scoped settings/preflight/storage guard 8 passed, 132 assertions.
- Integrated SQLite 749 passed, 24 expected skips, 17,282 assertions. Fresh PostgreSQL: verified elcomware_freshcheck, Missing foreign-key indexes: 0, Media storage is healthy.
- Hosted PR #255 source head d42b1362f70db45882c66dc1349f7cbe314c0c80, run https://github.com/elcomware/workspace/actions/runs/51302845430: success. Pest 24 skipped, 739 passed (16465 assertions); PHPStan [OK] No errors; Pint PASS 1707 files; VP 923 formatted, 452 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy. SSR/TypeScript and fresh PG passed.

## Screenshots

No UI changes in this slice. Actual isolated synthetic session UI and native PG/Redis runtime proof exist; neither is actual deployment to a staging host.

## Self-review against the guide

The effective configuration checker fails closed without connecting, emitting secrets or accepting real credentials. No change to workflows/locks. Host and provider acceptance remain distinct.

## Data

No real database, mail, integration, deployment or provider actions. Disposable synthetic PostgreSQL only. No new migrations.

## Speed

No new hot-path queries. Guard checks effective config at explicit operational preflight. Scheduler hands recurring work to the queue.

## Questions and gaps

Report-only final hosted check and both actual native/container staging rehearsals on approved infrastructure. TLS, least privilege, supervised worker/scheduler, backup and restore/restart/rollback still require host evidence. No production readiness assertion.
