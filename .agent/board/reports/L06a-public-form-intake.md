# L06a · Named public form submission policies

## Scope

Contact and careers have distinct short and sustained rate-limit policies shared across both languages, preserving existing validation and idempotent application intake. No third-party verification service, mail, live deployment or hosting configuration change.

## Verification

- Route registration test red before implementation, then policy tests green (2 tests, 16 assertions).
- Isolated SQLite public form, careers, sales and catalogue regressions: 12 tests / 275 assertions passed. An initial local invocation lacked a test-only application key; the corrected isolated run passed.
- Scoped Pint and diff check passed.
- Hosted source CI [51381451656](https://github.com/elcomware/workspace/actions/runs/51381451656) successful at `06135bc048e0a8e815f000eff0bc819832ded1ae`.

## Remaining

Private staging visitor traffic, shared persistent cache, real-browser retry feedback and the approved ingress contract must be verified. Provider-based human verification, if necessary, is a separate configuration and privacy review. No public switch approved.
