# C6a · Provider-neutral PayDunya hosted checkout adapter

## What I did

Implemented transport only; disabled until a separately approved and verified account and subsequent order/payment integration exist.

- `app/Contracts/Commerce/`: neutral resolver, null fallbacks, immutable exact whole-XOF request, pre-create context, stored attempt identity, session, status and redacted exception. No concrete provider in the contracts. Historical provider/mode/merchant context cannot be silently switched; create requires a previously claimed context.
- `Modules/Integrations/app/Services/Contracts/`: resolve configured selection for new attempts, provider-specific implementation only inside Integrations; fixed official HTTPS URLs, credential separation, no redirects/retries, 3-second connect/10-second request timeout, bounded accepted response body, explicit verification of immutable identity and amount on authoritative read. Provider notification returns only checked trigger identity; no actual payment processing.
- `config/commerce-checkout.php`, `config/integrations-paydunya.php`: fail-closed configuration; names and operational activation requirements documented in `deploy/production/PAYDUNYA-HOSTED-CHECKOUT.md`. No actual environment files modified.
- `Modules/Integrations/tests/Feature/PayDunyaHostedCheckoutTest.php`: synthetic HTTP fakes, known statuses, missing/invalid config, old-provider selection, merchant/session pinning, exact currency and amount, invalid responses and no automatic retry. No account setup or external payment HTTP request.

## Checks

| Check                         | Command                                                                                       | Real final output line                                                                                |
| ----------------------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| Targeted Pest (local)         | `vendor/bin/pest Modules/Integrations/tests/Feature/PayDunyaHostedCheckoutTest.php --compact` | `{"tool":"pest","result":"passed","tests":11,"passed":11,"assertions":77,"duration_ms":345}`          |
| Whole Pest                    | `vendor/bin/pest --parallel`                                                                  | Not run locally; existing hosted CI gate on exact branch.                                             |
| TypeScript                    | `npm run types:check`                                                                         | Not run locally; no frontend source changed, existing hosted CI gate.                                 |
| PHPStan (whole repo)          | `vendor/bin/phpstan analyse --memory-limit=2G --no-progress`                                  | `{"tool":"phpstan","result":"passed","errors":0}`                                                     |
| Pint (whole repo)             | `vendor/bin/pint --test`                                                                      | `{"tool":"pint","result":"passed"}`                                                                   |
| vp                            | `npm run check`                                                                               | `pass: All 1270 files are correctly formatted`; `pass: Found no warnings or lint errors in 534 files` |
| Module isolation (whole repo) | `php scripts/agent/xmod.php`                                                                  | `0 refs`                                                                                              |
| Tokens (whole repo)           | `python3 scripts/agent/tokenize.py`                                                           | `TOTAL {} dry run`                                                                                    |
| Media doctor                  | `php artisan media:doctor`                                                                    | Not run locally; existing hosted fresh-install gate.                                                  |
| Fresh PostgreSQL              | CI fresh install                                                                              | Not run locally; existing hosted CI gate.                                                             |
| Migration on owner database   | `php artisan migrate`                                                                         | Not run, no schema changes; no owner database access.                                                 |
| PostgreSQL index audit        | `php artisan db:index-audit`                                                                  | Not run, no new schema/indexes.                                                                       |

Test-first observation: initial 3 tests failed on missing contract; initial implementation 3/28 passed. Identity/resolver extension first failed only on absent interfaces, then 8/56 passed; pre-create context test initially failed on absent context class, then 9/60 passed. Final 11/77 passed including separated synthetic live and sandbox modes and redacted errors. Exact PHP 8.4.29 with existing lock dependencies, no lock edits. Hosted CI results must be checked against the final head before merge.

## Screenshots

None; no screen, public route or user interaction changed.

## Self-review against the guide

03/04/05 not applicable: no frontend copy or layout changed. 02 module isolation passes, neutral DTOs have no Eloquent or provider dependency. Only one transport reads secrets from validated per-call config. No third-party SDK. No account, live or sandbox request. Source docs referenced in deployment guide; sample credentials never copied. Static IPN hash is not a body signature, and no confirmation state is inferred from a callback.

## Data

No migration, seed, accounting record, credential, or customer record changed. No calls to the owner's database. The transport trusts only the previously stored accepted order facts supplied by later C6b. No order, ledger or entitlement writes.

## Speed

No database queries, indexes or cache. No retry on create; transport timeout bounded. Later integration must queue calls and freeze context in a committed claim before network I/O. No jobs or public request handlers introduced today.

## Questions and gaps

- C6b durable claim, identity persistence, notification endpoint, asynchronous authoritative confirmation, deduplication and audited Finance/fulfilment are separate. Return or IPN never proves payment. Missing/malformed or mismatched verification throws a neutral exception (unknown), never a fabricated status. A lost create response remains indeterminate and cannot be automatically retried.
- The official confirm example omits independent currency. XOF is explicitly required and echoed in order metadata; merchant's actual account currency must be verified during onboarding. If actual confirm includes currency, it must agree. The provider's response and payment status schema must be tested against the real sandbox before launch; no such requests were authorized.
- Account ID is operator-assigned and must correspond to approved actual credentials. One configured account per mode in this first adapter; replacing a merchant requires reconciliation before removing the old credentials, or later explicit merchant registry. No provider approval, channel activation, fees, payout, merchant terms or live readiness established by this transport.
