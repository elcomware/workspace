# C6 · Automatic buyer checkout start

## What I did

Connected the already reviewed seller/publication-specific automatic checkout policy to explicit authenticated buyer Start. Ordinary eligible digital purchases now enqueue a durable order-scoped preparation, create reviewed invoice and receivable evidence via the existing Finance system action, then hand off to the same guarded hosted checkout worker. A separate human action per ordinary purchase is not required. Existing staff-reviewed reservation flow remains unchanged.

- `AutomaticBuyerCheckoutRequest`, its migration and `RunAutomaticBuyerCheckout` track the durable order-scoped generation, revalidate the current buyer and exact policy, and call the canonical preparation outside the HTTP transaction. Existing reservation enqueue is reused; new provider call is never made from the request.
- `FinanceBuyerCheckout` exposes Start for a current unbilled eligible selected order, pending state for queued work, and exact guarded handoff. `BuyerCheckoutEligibility` rechecks automatic policy and adapter destination support, including before browser continuation. Settled payment remains independent verified Finance evidence.
- `Modules/Portal/routes/web.php` isolates existing review, payment show, start, continue, return and refresh throttle budgets without raising any limits or changing session blocks.
- Portal copy distinguishes accepting an order from initiating a charge; unbilled start text does not invent a remaining balance. EN/FR canonical catalogues regenerated.

## Checks

| Check                              | Command                                                                                                       | Real final output                                                                       |
| ---------------------------------- | ------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| Actual PostgreSQL                  | AutomaticCheckoutPreparationTest, BuyerCheckoutRequestTest, BuyerCheckoutStatusTest, CommerceBuyerPaymentTest | 4 passed / 280 assertions; includes independent five-start burst limit and rapid return |
| Whole Pest                         | `vendor/bin/pest --parallel`                                                                                  | Not run locally; hosted exact gate pending                                              |
| TypeScript                         | `npx tsc --noEmit`                                                                                            | Exit 0 after Wayfinder form generation                                                  |
| Scoped PHPStan                     | Changed Finance PHP source                                                                                    | passed, errors: 0                                                                       |
| Whole PHPStan                      | `vendor/bin/phpstan analyse --memory-limit=2G`                                                                | Not run locally; hosted exact gate pending                                              |
| Scoped Pint                        | `vendor/bin/pint --test` changed PHP files                                                                    | passed                                                                                  |
| Whole Pint                         | `vendor/bin/pint --test`                                                                                      | Exact hosted gate pending                                                               |
| Whole frontend                     | `npm run check`                                                                                               | All 1400 files correctly formatted, no warnings or lint errors in 569 files             |
| Module boundary                    | `php scripts/agent/xmod.php`                                                                                  | 0 refs                                                                                  |
| CSS token audit                    | No CSS changed                                                                                                | Not applicable                                                                          |
| EN/FR canonical catalogue          | `php scripts/agent/build-translation-catalogues.php --check`                                                  | 6411 translation keys each; consistent                                                  |
| Media doctor / standard fresh seed | Whole hosted CI                                                                                               | Not separately run locally this slice                                                   |
| Owner migration                    | `php artisan migrate`                                                                                         | Intentionally not run on owner data                                                     |
| PostgreSQL index audit             | `php artisan db:index-audit`                                                                                  | Missing foreign-key indexes: 0                                                          |

## Screenshots

No new layout: existing actual selected buyer payment screens retained, including previously verified English/French responsive light/dark matrix. Independent integrated three-product PostgreSQL acceptance passed 3 tests / 395 assertions across file, signature and letterhead with rapid real routes, verified posting and grant, private result and replay/foreign/hold denial. Actual browser matrix is in progress; fake provider only, no live credentials, traffic or production data.

## Self-review against the guide

Existing selected order and its real canonical money remain visible. Chiselled shared controls and compact HelpTip unchanged; no extra navigation or redundant labels. The new unbilled purchase copy is localized. The review page no longer incorrectly claims that payment is always unavailable; accepting the reviewed order does not charge the buyer.

## Data

One additive migration `2026_12_26_000252_create_automatic_buyer_checkout_requests.php`, unique tenant/order identity and buyer FK index, state and generation checks. Opaque order ID through the existing accepted-order contract; no cross-module storage dependency. No seeders or owner database changed. Synthetic PostgreSQL verified the existing one-shot continuation and deliberately revoked policy denied further start. No live provider calls.

## Speed

One selected buyer/order lookup, no new broad list queries or unbounded scans. Existing reviewed automatic preparation measured 375 SQL queries and 185 ms on the synthetic test. The two existing-worker stages run asynchronously on the dedicated same-database `commerce_checkout_database` / `commerce-checkout` queue. No authorization/financial status caches. Exact independent rates prevent one route's reads from consuming another route's mutation budget.

## Questions and gaps

Explicit owner-reviewed scope, existing fiscal/income/clearing policy and valid current buyer proof required. Independent automatic preparation, buyer start, provider dispatch, confirmation and capture configuration gates remain disabled by default. Existing authenticated queue supervision from the payment-start slice remains necessary. No production activation, no live provider request or new automatic payment claim. No same-session reopen; verified confirmation remains the canonical path.
