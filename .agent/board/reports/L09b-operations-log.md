# L09b · Privacy-aware rotating application log

## Scope

Opt-in error-or-higher operations channel uses a fixed JSON schema (time, severity, coarse category), daily rotation, 14-file retention, private ownership mode and file locking. Messages, raw exception content, request or user context and arbitrary event names are omitted. The framework emergency fallback is non-recording when this Linux production channel is selected; staging discard is unchanged.

## Verification

- Isolated rotating-file test red before channel registration, then 1 test / 10 assertions passed, checking actual file, category, fixed schema, omitted synthetic private text, warning exclusion and permissions.
- Related preflight and failed-job tests: 6 tests / 69 assertions passed, including the rotating-file test. Scoped PHPStan 0 errors and Pint passed.
- Production-mode isolated config bootstrap confirmed the non-recording emergency fallback.
- Hosted source CI [51382770756](https://github.com/elcomware/workspace/actions/runs/51382770756) successful at `44e3acb6ec97305ba3c8f2ebae05dd223c862d05`.

## Remaining

Actual host writable log volume, retention and availability alerting plus all independent service logs require separate rehearsal; no raw stack or payload should enter operational monitoring. No live activation or deployment.
