# C0b · Digital commercial preparation

## What I did

- Added a separate server-only prepared-digital contract. It never authorizes a purchase, payment, license or entitlement. Existing fixed-request selection and Sales flow remain unchanged.
- A file-backed policy pins a checked private release, version, revision, identity and checksum. Draft and approval require actual current actor visibility through the bounded Media picker; the internal read rechecks eligibility and the exact pin. No paths, URLs or raw asset IDs are accepted or sent to the picker.
- Premium and generation policies require a registered versioned capability, exact supported duration or output format and one generation quota. The default registry is empty; no fictional feature or generator is offered.
- Digital prices require a reviewed positive exact total. Existing zero fixed-scope request is unchanged and is not a paid entitlement. The approval UI distinguishes commercial preparation from availability.
- The Sales order migration's forward schema is unchanged. Its down path now refuses to destroy populated orders or lines.

## Checks

| Check                                        | Command                                                                              | Real final output                                             |
| -------------------------------------------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------- |
| Focused                                      | Catalogue PurchasePolicyTest, Sales SalesOrderTest, Media DigitalReleaseTest         | 22 passed, 205 assertions                                     |
| Whole static                                 | vendor/bin/phpstan analyse --memory-limit=2G                                         | passed, errors 0                                              |
| Whole PHP format                             | vendor/bin/pint --test                                                               | passed                                                        |
| Whole frontend                               | npm run check                                                                        | 1308 files formatted; no warnings or lint errors in 551 files |
| Build                                        | npm run build:ssr                                                                    | client and SSR built; SSR built in 2.94s                      |
| Architecture                                 | php scripts/agent/xmod.php                                                           | 0 refs                                                        |
| CSS tokens                                   | python3 scripts/agent/tokenize.py Modules/Catalogue/resources/css/offers-premium.css | TOTAL {} dry run                                              |
| Localization                                 | php scripts/agent/build-translation-catalogues.php --write                           | en 6029, fr 6029; consistent                                  |
| Full Pest, typecheck, PostgreSQL and archive | Exact hosted workflow                                                                | pending                                                       |

## Screenshots

Actual isolated app; synthetic organization only. Selected a real checked release in the staff picker, saved draft and approved. EN desktop 1440 and FR dark phone 390 showed no horizontal overflow and no JavaScript page errors; locale request 303. Rechecked after integrating current main and compacting review spacing. Evidence retained separately, not in this public repository.

## Self-review against the guide

Shared Combobox (remote search), HelpTip, DateField, Panel, Button and locale-aware exact money. No local color values or bespoke picker. Production capabilities remain unavailable until actual provider configuration and the remaining Commerce gates.

## Data

No forward schema changes or real data mutations. The rollback guard prevents destructive removal of populated Sales history; test setup and browser use synthetic SQLite. Deploy rollback should retain the forward database and require verified backup/restore review.

## Speed

The release picker is bounded to 25 reviewed metadata choices, server search and fixed debounce. It does not read bytes. Only selected release is revalidated; visibility is checked once per distinct release per policy page. No public checkout or payment call; no added index or cache.

## Questions and gaps

The buyer, issued payable, authoritative settlement, fulfillment and provider activation gates remain separate. No provider credentials, live payments, live product publication, or deployment. The empty runtime capability registry intentionally prohibits approving unsupported premium and generation products.
