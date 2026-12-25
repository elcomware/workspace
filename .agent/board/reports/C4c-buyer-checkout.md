# C4c · Verified buyer order review and order directory

## What I did

Added the signed-in, verified external buyer review and redacted order directory using the actual prepared digital policy, Portal recorded consent and the canonical Sales accepted-order action. No payment or delivery claim is made.

- Catalogue `PreparedDigitalOffers` and `ApprovedDigitalOffers`: resolve the seller's actual current approved currency, and separately expose a metadata-only public review candidate. Public GET never enters private Media storage checks.
- `app/Support/PublicCommerce.php`, `config/workspace.php`, public offer page: explicit default-off `WORKSPACE_COMMERCE_ORDER_REVIEW` gate, truthful review CTA, existing fixed-service-request and enquiry paths retained. The actual Sales adapter must be installed; no client-cookie session driver.
- Portal `CommerceCheckoutController`, `CommerceReviewSession`: verified external buyer, server-held short-lived review witness and explicit consent, exact current policy rechecked by the canonical intent/order services. No price or identity supplied by the client is trusted. Replay of the same review returns the same actual order.
- Portal `CommerceIntents::consumedForBuyer` and `CommerceBuyerOrders`, Sales `BuyerOrderReads`: live current verified identity/epoch, exact consumed intent and immutable order pin checked in a bounded 25-record batch; only own safe order metadata is returned. No internal identity fingerprint, asset, token, commercial pin, or provider reference enters props.
- Premium route-owned review and client orders screens: compact two-column layout, existing public brand, actual published cover when assigned, compact type icon otherwise, real bilingual terms and price, no active payment method, receipt or unverified download control.
- `CommerceCheckoutTest` and shared actual digital synthetic release fixture: gate, verified consent/replay, exact directory ownership, stale verification/terms and no public release-directory invocation.

## Checks

| Check                                    | Command                                                                                                                                                                                              | Real final output                                                  |
| ---------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------ |
| PostgreSQL HTTP, C1b and verified intent | `vendor/bin/pest tests/Feature/Workspace/Portal/CommerceCheckoutTest.php tests/Feature/Workspace/Sales/DigitalOrderAcceptanceTest.php tests/Feature/Workspace/Portal/VerifiedCommerceIntentTest.php` | result passed, 13 tests, 250 assertions                            |
| SQLite checkout and C1b                  | `vendor/bin/pest tests/Feature/Workspace/Portal/CommerceCheckoutTest.php tests/Feature/Workspace/Sales/DigitalOrderAcceptanceTest.php`                                                               | result passed, 8 tests, 181 assertions                             |
| TypeScript                               | `node_modules/.bin/tsc --noEmit`                                                                                                                                                                     | exit 0                                                             |
| PHPStan                                  | `vendor/bin/phpstan analyse --no-progress --memory-limit=512M`                                                                                                                                       | result passed, errors 0                                            |
| PHP formatting                           | `vendor/bin/pint` (changed PHP files)                                                                                                                                                                | result passed                                                      |
| Frontend formatting/lint                 | `npm run check`                                                                                                                                                                                      | 1,299 correctly formatted; no warnings or lint errors in 551 files |
| Production frontend                      | `npm run build`                                                                                                                                                                                      | built in 3.87s                                                     |
| Module boundaries                        | `php scripts/agent/xmod.php`                                                                                                                                                                         | 0 refs                                                             |
| CSS tokens                               | `python3 scripts/agent/tokenize.py Modules/Portal/resources/css/commerce-buyer.css`                                                                                                                  | TOTAL {} dry run                                                   |
| Canonical catalogues                     | `php scripts/agent/build-translation-catalogues.php --write`                                                                                                                                         | 6,133 keys per locale, consistent                                  |
| Fresh install                            | `php artisan migrate:fresh --force`                                                                                                                                                                  | dedicated synthetic PostgreSQL browser database completed          |
| Complete repository hosted gates         | Exact final PR                                                                                                                                                                                       | Pending                                                            |
| Owner environment                        | Not run                                                                                                                                                                                              | No owner/staging/production database or live provider touched      |

## Screenshots

Actual production-mode browser, synthetic-only buyer accounts: English/light 1440 and French/dark 390, French/dark directory also 1440. Public offer to verified sign-in, actual review with consent disabled until checkbox, canonical order acceptance, own order confirmation. Each buyer saw their own distinct order reference. No page errors or measured horizontal overflow. Screenshots saved to Library. The example deliberately has no published product image; no fictional image or blank oversized placeholder was used.

## Self-review against the guide

Shared logo, small semantic icons, chiseled controls, canonical translations and exact decimal formatting. Dark logo contrast and mobile review spacing were corrected after seeing the actual browser. Additional 1180/device-locale matrix and full hosted gates are not claimed locally.

## Data

No schema migration or production seeder changes. The existing C1b immutable acceptance and private release authorities remain unchanged. Only disposable synthetic test databases and test helper. No real orders, email, provider call, payment, grant or private file delivery.

## Speed

Public candidate only uses current Catalogue policy/publication/seller metadata; a regression spy proves no private release directory or byte-integrity method is invoked. Full existing eligibility is checked at authenticated review/acceptance, with full stream verification remaining in its designated queued delivery gate. Order directory limits to 25 and batch-eager-loads the associated Sales records; no per-order billing lookup or private storage call. No new persistent cache, queue or index.

## Questions and gaps

The default gate is **off**. This is actual order acceptance only, not checkout payment, settlement, downloadable content, entitlement, or guest account creation; those require separate authorities and explicit activation. Payment and delivery status is displayed as unavailable, not assumed unpaid or paid. Do not change DNS, deploy, enable the gate, or contact a payment provider.
