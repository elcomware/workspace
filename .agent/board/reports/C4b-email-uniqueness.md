# C4b prerequisite · Normalized identity uniqueness

## What I did

Added a unique expression index on `lower(email)` for PostgreSQL and SQLite, matching existing WorkspaceUserProvider lookup. Kept the existing nonunique lookup index and case-preserving stored emails; no address, password, verification date, ID or account row is rewritten, merged or deleted. A populated preflight counts duplicate groups and affected users inside a PostgreSQL transaction with user writes blocked during check/index creation. It refuses migration if duplicates exist, showing aggregate counts only; no address diagnostic. Unsupported driver refuses rather than implying protection. Down drops only the new additive constraint, not user data.

Added read-only `php artisan workspace:audit-normalized-emails` command with aggregate duplicate-group and affected-user count plus failure status if review required. Run it on the intended staging/production database only after operator approval and read access; any ambiguity must be resolved by authorized operator outside this migration. No owner database was audited or changed. Normalized profile validation excludes the current exact user ID, gives generic duplicate validation if a legacy mixed-case email belongs to someone else, and catches a unique constraint race after validation with transaction rollback and same generic email error. Existing Fortify/invite-only admission policy unchanged; no guest signup, role, User creation flow or mail enabled by this prerequisite.

## Checks

| Check                                        | Result                                                                                                                                                             |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Test-first                                   | Before code: database unexpectedly permitted lowercase duplicate, profile accepted collision instead of validation, migration absent.                              |
| SQLite backend/auth/profile                  | 15 passed, 132 assertions with only Vite-dependent profile page display excluded.                                                                                  |
| Actual PostgreSQL 17.12 backend/auth/profile | 15 passed, 132 assertions, isolated loopback c5_fixture with synthetic process-only application key.                                                               |
| Scoped PHPStan                               | 0 errors for migration, audit, validation, profile controller and auth tests.                                                                                      |
| Pint                                         | All touched PHP files formatted.                                                                                                                                   |
| Full local profile set                       | Initial 14/15; display test failed `ViteManifestNotFoundException` in fresh backend-only worktree. No app-source workaround. Hosted full build/test gate required. |

Synthetic populated legacy duplicate fixture reports 2 groups/4 affected users, exits failure, refuses adding index, retains original addresses and password hashes. Nested rollback restores exact unique constraint. Fresh synthetic database refuses case collision without changing legacy casing. Existing login/2FA/reset and ambiguous-case fail-closed behavior preserved: legacy ambiguity fixtures temporarily drop new constraint within isolated test rollback only, not production. Existing current user can update own normalized address; another legacy email gives generic form error. Deterministic conflict inserted just before actual profile save causes unique-index rejection and rollback, not 500 or user mutation. No actual User records read or changed.

## Screenshots

None, identity prerequisite and backend validation only. Existing profile visual and full Vite-dependent tests are unchanged and hosted verification remains required.

## Self-review against the guide

No generic signup change, no credential bypass, no replacement account association, no raw addresses in ambiguity diagnostics. Existing login normalization and legacy fail-closed behavior remain. Profile error is generic. New customer credential creation is a later approved commerce-specific flow after actual mailbox proof and consent; this index alone does not authorize signup. Existing database collation/lower function semantics preserved, not new Unicode normalization. An operator should handle legacy whitespace/other noncanonical email anomalies separately, and a future guest creation check must refuse ambiguous destination rather than silently attach.

## Data

Additive unique lower(email) expression on supported drivers, existing original exact unique and lookup indexes preserved. Existing addresses not normalized in storage by migration. Populated migration refusal deliberately requires operator review rather than deletion/merge. PostgreSQL preflight/index transaction blocks concurrent user writes; schedule migration after audit during suitable maintenance window. No owner database migration performed. No lock or workflow changes.

## Speed

Existing normalized lookup remains indexed; new unique expression prevents concurrent collision across identity writers. Aggregate audit only on request; no per-user output, no authentication query changes beyond normalized generic validation. No N+1. Retaining prior lookup index simplifies safe reversibility; any later redundant-index cleanup needs explicit migration review.

## Questions and gaps

Before activation, run the aggregate read-only audit on authorized intended database and resolve any duplicate normalized identity manually; no automatic merges/deletions. Full hosted CI including Vite build required. Guest verification remains separate short-lived proof flow, ordinary authentication preserved for existing accounts and no production email/signup/checkout/deployment in this prerequisite.
