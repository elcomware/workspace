## What I did

Added private Finance endpoints for independently approved invoice tax policies: inspect, explicitly activate, and permanently revoke a version; calculate an internal draft estimate; and read saved estimates by invoice and fiscal year.

- The workflow is available by default on PostgreSQL, regardless of the application environment. There is no usable default rate or activation. An emergency stop disables new activations and estimates, but not revocation or history.
- Activation requires organization-wide Access management, another person than the policy author or review requester, and the exact protected approval against the unchanged policy and source. Synthetic policies cannot qualify. The activation has prospective dates within the policy and one selected entity fiscal year.
- Calculation uses the newest applicable treatment version before checking eligibility, not a fallback to an old version. Both today's date and the assessment date must be in the active window. Revocation blocks subsequent calculations, including backdated assessment. The service rechecks authority under entity and invoice locks.
- Exact calculation uses configured rate and reviewed basis/rounding. History stores the fiscal boundaries in force at activation, basis, exact amounts and line fingerprint. A later calendar change does not rewrite those records.
- No changes to official invoices, draft lines, issue or payment rules, journals, client access, public settings or the existing synthetic estimate flow. No new UI in this slice.

## Checks

| Check                                                                                                  | Actual output                                                                                      |
| ------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- |
| Test-first HTTP endpoint                                                                               | Expected new GET 200, received 404 before implementation.                                          |
| PostgreSQL 17 synthetic database: reviewed flow plus development estimates and protected policy review | 10 passed, 356 assertions.                                                                         |
| In-memory SQLite: same scoped suite                                                                    | 21 passed, 360 assertions including Access legal-entity tests; 3 deliberate PostgreSQL-only skips. |
| PostgreSQL foreign-key index audit                                                                     | Missing foreign-key indexes: 0.                                                                    |
| Scoped Pint and PHPStan                                                                                | Pint passed, PHPStan 0 errors.                                                                     |
| Whitespace                                                                                             | `git diff --check` passed.                                                                         |

The actual protected-HTTP test covers unauthorised roles, separate author/requester/activator, missing approval, source drift before and after activation, future version precedence, cross-year refusal, a July fiscal boundary, a later fiscal-calendar change, private history, and revocation while disabled. It verifies existing invoice/line/ledger/payment state byte-for-byte or by unchanged counts. The audit stores identifiers, not monetary values or citations.

## Screenshots

Not applicable: backend only.

## Self-review against the guide

Private JSON responses include `private, no-store`. Existing app verification/tenant middleware remains required. The Access contract exposes approval actor identifiers only internally; existing serialized review data is unchanged. No dependencies, route changes outside the reviewed tax group or lockfile edits.

## Data

Three additive tables, scoped foreign keys, and an immutable application write path. All positive test values are fictional test fixtures, not app defaults, seeds or legal rates. Neither owner data nor a production deployment was used.

## Speed

The policy search reuses the existing treatment/effective-date index. History is indexed, optionally filtered by frozen fiscal year, and paginated with an ID cursor. No background or external calls.

## Questions and gaps

A jurisdiction-qualified accountant must supply and approve the company's actual effective rates, basis and rounding. This slice is an internal draft calculation, not a statutory determination or a posting workflow. The separate in-app settings and history screens and broader hosted gate remain outside this lane. The archive HTTP regression confirms historical reads and revocation remain available while new activation and calculation are denied. A separate two-session PostgreSQL probe verified the archive update blocks on the same entity row lock (55P03 with a short timeout) and the next locking read observes the committed archive. The probe did not involve a deployed host.
