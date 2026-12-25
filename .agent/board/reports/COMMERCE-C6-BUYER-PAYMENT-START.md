# C6 · Buyer payment start and verified return

## What I did

Added a selected digital-order payment workbench with an explicit, authorized start, one-shot hosted destination, safe return and confirmation refresh. The existing reviewed reservation, actual Finance posting and entitlement authorities remain the source of truth. The feature is independently disabled by default.

- `app/Contracts/Commerce` defines narrow buyer status, start and destination interfaces with a null default.
- `Modules/Finance/app/Services/Contracts/FinanceBuyerCheckout.php` revalidates current buyer proof, reviewed reservation, exact provider context, billing and hold state; queues one durable request and releases only the protected exact session destination.
- `Modules/Finance/app/Jobs/RunBuyerHostedCheckout.php` invokes canonical preparation and dispatch outside the HTTP transaction. The existing confirmation job and capture-to-ledger finalizer perform authoritative confirmation, posting and delivery.
- `Modules/Portal/app/Http/Controllers/CommercePaymentController.php`, Portal routes and `commerce-payment.tsx` add the EN/FR selected-order view, explicit actions, pending confirmation and verified settlement. Return parameters never establish payment status.
- The sandbox adapter validates the exact deterministic browser destination. URL binding and one-shot release are additive, with legacy null bindings unavailable rather than presumed valid.

## Checks

| Check                    | Command                                                                             | Real final output line                                                                                                                                                                      |
| ------------------------ | ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Targeted PostgreSQL Pest | BuyerCheckoutRequestTest, BuyerCheckoutStatusTest, CommerceBuyerPaymentTest         | 3 passed (183 assertions)                                                                                                                                                                   |
| Provider adapter Pest    | PayDunyaHostedCheckoutTest                                                          | 16 passed (148 assertions)                                                                                                                                                                  |
| Whole Pest               | `vendor/bin/pest --parallel`                                                        | Not run locally; exact hosted gate pending                                                                                                                                                  |
| TypeScript               | `npx tsc --noEmit`                                                                  | Exit 0                                                                                                                                                                                      |
| Scoped PHPStan           | Changed PHP source and tests                                                        | [OK] No errors                                                                                                                                                                              |
| Whole PHPStan            | `vendor/bin/phpstan analyse --memory-limit=2G`                                      | Not run locally; exact hosted gate pending                                                                                                                                                  |
| Scoped Pint              | Changed PHP source and tests                                                        | PASS                                                                                                                                                                                        |
| Whole Pint               | `vendor/bin/pint --test`                                                            | Not run locally; exact hosted gate pending                                                                                                                                                  |
| Whole frontend           | `npm run check`                                                                     | All 1384 files correctly formatted; no warnings or lint errors in 566 files                                                                                                                 |
| Module isolation         | `php scripts/agent/xmod.php`                                                        | 0 refs                                                                                                                                                                                      |
| CSS tokens               | `python3 scripts/agent/tokenize.py Modules/Portal/resources/css/commerce-buyer.css` | TOTAL {}                                                                                                                                                                                    |
| Canonical catalogues     | Generator and locale check                                                          | 6338 keys, EN/FR                                                                                                                                                                            |
| Client and SSR build     | `npm run build`                                                                     | Exit 0                                                                                                                                                                                      |
| Media doctor             | `php artisan media:doctor`                                                          | Failed in disposable browser fixture storage: missing symlink and fixture orphans; subsequent scratch-only repair still reported missing files. Hosted standard fresh-install gate pending. |
| Fresh install            | Verified scratch PostgreSQL database, `php artisan migrate:fresh --seed --force`    | Completed successfully                                                                                                                                                                      |
| Owner database           | `php artisan migrate`                                                               | Not run against owner database (intentionally)                                                                                                                                              |
| PostgreSQL index audit   | `php artisan db:index-audit`                                                        | Missing foreign-key indexes: 0                                                                                                                                                              |

## Screenshots

Actual browser gallery: `storage/agent-review/buyer-payment-final/index.html` (local evidence, not committed). Sixty matrix captures at 1440, 1180 and 390 pixels, English/French, light/dark, across start, preparing, ready, return pending and verified paid, plus the submitted transition. All 60 matrix states reported zero horizontal overflow and no page errors. The owner-ready evidence gallery is retained in the project review handoff. A complete FR dark phone run explicitly started, continued, returned and refreshed; the fake-provider confirmation produced one durable capture, posting, payment and entitlement. Production was not contacted.

## Self-review against the guide

Uses existing portal shell, shared chiselled controls, localized HelpTip and compact selected-order hierarchy. No duplicate payment instructions, provider URL in properties or invented paid state. EN/FR uses canonical catalogue, including singular French order amount. The separately reviewed automatic ordinary-sale reservation policy is not part of this slice, so the start action currently needs an existing reviewed reservation. No unverified resume action is shown.

## Data

Additive migration `2026_12_26_000247_create_hosted_checkout_buyer_requests.php` adds durable buyer request and protected URL/release evidence. No seeders changed and no owner database migrated. Synthetic PostgreSQL fixture proof: one buyer request, claim, session, observation, posting, payment and entitlement. Foreign buyer, forged return fields, URL transposition, legacy null binding and repeated release are refused or safely unavailable.

## Speed

Selected order uses the existing bounded page of at most 25 consumed intent projections, one selected lookup, no broad order-by-order payment read. The new unique reservation/source index prevents duplicate request; existing session and confirmation keys serve exact scoped lookups. Dedicated database queue `commerce_checkout_database` / `commerce-checkout` stores the request and job in one transaction. Preparation and provider call occur outside HTTP; existing confirmation and posting workers remain separate. No cache of buyer authorization, settlement or hosted URL. Exact SQL count was not measured in this task.

## Questions and gaps

- Required before buyer activation: `WORKSPACE_CHECKOUT_BUYER_ENABLED` and explicit bounded `WORKSPACE_CHECKOUT_BUYER_RELEASE_SECONDS`; independent reviewed dispatch, confirmation and capture gates remain disabled by default. Configure and supervise `php artisan queue:work commerce_checkout_database --queue=commerce-checkout` and the existing capture-completion queue worker. No secrets or actual configuration values in Git.
- Sandbox-only provider destination, no live provider call or production activation.
- Ordinary automatic sale preparation and policy review remain separate. This work never invents staff approval, creates an accepted order, or starts a new charge when a released session cannot be safely resumed.
- One-shot return pending offers confirmation refresh and support; same-session resume is deliberately unavailable until an authoritative current provider pending response and renewed eligibility/local-window guard justify it.
- Exact final whole repository CI and normal fresh media doctor still need independent verification.
