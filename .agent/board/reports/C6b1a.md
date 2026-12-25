# C6b1a · Exact checkout conversion and provider capability

## What I did

- `app/Contracts/Commerce/CheckoutMinorUnits.php` converts only the canonical four-place server-owned accepted decimal using the frozen integer currency precision (0–4). It rejects nonzero discarded fractional digits rather than rounding, malformed/nonpositive values, unrepresentable scales, and values above the shared positive safe integer bound. Decimal-to-minor conversion is string arithmetic before a checked integer cast; no floating point or provider assumptions.
- `CheckoutRequest.php` exposes the existing safe maximum as one constant for both DTO validation and conversion.
- `HostedCheckout.php` requires `contextForCurrency(string): ?CheckoutContext`. The null implementation always returns null, and PayDunya checks XOF before returning its validated configured context. Existing general `enabled/context` are only configuration readiness, not evidence of currency eligibility. A later attempt claim must internally call the currency-specific capability with the actual accepted currency, not accept a browser or caller-selected context. No network calls.
- Separate pure and fake-only tests cover valid 0–4 scales, exact first minor unit, safe upper limits, malformed/type/precision/overflow failures, unknown/null/disabled/unsupported currency, and zero provider HTTP. Deployment guidance documents the frozen accepted decimal and required currency-specific context.

## Checks

| Check                         | Command                                                                                                                                          | Actual result                                                                                                                                                                                  |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Targeted PHP 8.4.29           | `php vendor/bin/pest tests/Unit/Commerce/CheckoutMinorUnitsTest.php Modules/Integrations/tests/Feature/PayDunyaHostedCheckoutTest.php --compact` | `{"tool":"pest","result":"passed","tests":16,"passed":16,"assertions":219,"duration_ms":485}`                                                                                                  |
| Whole PHP formatting          | `php vendor/bin/pint --test`                                                                                                                     | `{"tool":"pint","result":"passed"}`                                                                                                                                                            |
| Whole frontend lint           | `npm run check`                                                                                                                                  | All 1,291 files correctly formatted; no warnings or lint errors in 542 files                                                                                                                   |
| Module isolation              | `php scripts/agent/xmod.php`                                                                                                                     | `0 refs`                                                                                                                                                                                       |
| Whole static check            | `php vendor/bin/phpstan analyse --memory-limit=2G --no-progress`                                                                                 | Initial shared-resource SIGKILL (worker, not a source diagnostic); sequential retry with `--debug` and isolated temporary workspace: `{"tool":"phpstan","result":"passed","errors":0}`, exit 0 |
| Full hosted gates             | Unchanged exact-head CI                                                                                                                          | Required before integration, including whole Pest, PHP static, frontend build/type/lint, token and fresh PostgreSQL                                                                            |
| Media doctor / DB/index audit | Not run locally                                                                                                                                  | No media, schema or index change. Never access owner database.                                                                                                                                 |

Test-first observation: against the prior exact C6a2/C8 integration base, the 16-test suite initially had 13 passing and 3 failures on the absent converter/capability. After implementation, all 16 passed with 219 assertions. HTTP fakes forbid stray requests. The exact existing composer lock was reused with the official PHP 8.4.29 runtime.

## Screenshots

Not applicable: no screen, public endpoint, or enabled checkout flow.

## Self-review against the guide

The converter and capability contract are provider-neutral, while currency support stays inside the adapter. The converter uses only the accepted policy's frozen precision; it does not determine that currency's legal or merchant eligibility. Unsupported and unconfigured providers fail closed.

## Data

No migrations, payment attempts, orders, invoices, credentials, customer records, accounting or entitlement changes. No live or sandbox provider traffic. No lock or workflow change.

## Speed

No database, cache or network introduced. The converter uses bounded canonical input and a fixed maximum length comparison. Currency capability reads existing local validated provider configuration.

## Questions and gaps

C6b1 durable claims depend on the merged C1 accepted snapshot, C3b's immutable order-invoice authoritative payable/readiness and common transaction lock. C4 verified buyer binding and explicit sandbox approval are further gates for any provider dispatch or public route. This slice cannot create a payment attempt, confirm funds, mark an order paid, or grant access.
