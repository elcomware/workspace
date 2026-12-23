# L09a · Aggregate failed-job count

## Scope

Read-only aggregate count of database-backed failed jobs. No payload, exception details, retry, deletion or clearing. Unsupported or unavailable storage returns failure, not a false zero.

## Verification

- Isolated SQLite command tests red before implementation, then 2 tests / 8 assertions passed for zero, one synthetic record, no private exception output and unsupported configured storage.
- Scoped Pint passed.
- Hosted source CI [51381859273](https://github.com/elcomware/workspace/actions/runs/51381859273) successful at `d35b95fad73fc0ff02729297d8e36e2593681ef6`.

## Remaining

Run with the intended application identity on isolated staging, where the operator can establish the alert response. Independent rotating privacy-aware application logs and service logs, backup/restore, release rollback and the actual ARM deployment remain separate. No workflow, lockfile, schema or live environment change.
