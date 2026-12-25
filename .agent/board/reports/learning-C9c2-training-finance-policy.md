# C9c2 — Separate reviewed training finance policy

## Scope and changes

A purchased native training service now has its own independently reviewed
commercial income mapping and sandbox automatic-checkout policy scope.
The prior fixed-request and digital scopes remain unchanged and cannot
substitute for the training origin. The existing protected review,
tax/effective dates, clearing-account, seller and currency authority remain
in force. Training orders are accurately named in the Sales and Finance
registers in English and French.

The additive PostgreSQL migration allows only the new training/service scope;
it rejects rollback when reviewed training mappings are present, preserving
financial history. No rate, account, tax default, provider credential or
production configuration is added.

## Verification

The focused synthetic PostgreSQL test failed before the migration, then
passed for separate reviewed mappings. A second red-to-green check exercised
the protected sandbox automatic policy options, independent approval and
revocation. 21 assertions passed, including no policy for pending, fixed
or revoked scope and zero invoices, checkout reservations and grants.

Full SQLite: 1,028 passed, 23,481 assertions, 130 skipped (including PostgreSQL-only checks).

Fresh isolated PostgreSQL: 46 tests passed, 2,130 assertions; zero missing foreign-key indexes.

PHPStan, Vite+ formatting/lint, module-separation and SSR build passed.

## Remaining

No execution permit, invoice, transport dispatch or settlement is enabled
for training by this increment. These require the separate exact training
seat proof and purpose-specific accounting and dispatch evidence. Actual
provider sandbox onboarding and production deployment remain disabled.
