# P6b1 — Versioned scoring policy

## Delivered

An authorized performance manager publishes immutable scoring policy versions for one organization, questionnaire cycle and template version. Ordered inclusive grade-band minimums use bounded exact decimals; optional separate development/performance thresholds are allowed only on assessed axes. Explicit revision reason, expected predecessor and same-scope foreign key preserve previous versions. Development-only templates may configure growth thresholds without invented performance grade bands.

## Verification

- Test-first RED confirmed the policy service was missing. Actual SQLite and disposable PostgreSQL 17 each 3 tests, 24 assertions: exact precision, revision history and stale writes, cross-tenant/role denial, malformed ranges/duplicate codes and development-only policy. Whole PHPStan zero and touched Pint pass.
- No routes or live result changes. Source review and hosted exact checks remain required.

## Remaining

Pin this policy to each immutable moderation/result snapshot; perform manual rubric calibration, protected release, correction/acknowledgement and optional 9-box views. No automatic employment, pay, promotion or dismissal. No grade is inferred from incomplete evidence.
