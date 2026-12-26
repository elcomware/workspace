# A3c · Sales contact and account mutations

## What I did

Implemented independent contact creation, account creation and account short-code editing. The controller uses concrete resource grants and the actual domain actions recheck and lock the current grant inside each transaction. The contact action additionally needs account visibility. The existing short-code lock and immutable reference history remain unchanged. The contact workbench exposes only permitted create actions, including the nested account creation control. Contact duplicate advice searches actual contacts only, not unrelated pipeline briefs.

- Resource catalogue, concrete bootstrap mapping and migration 000063.
- Sales controller, CreateAccount and CreateContact actions, ClientShortCodeController and NumberingController.
- Contact workbench, contact form, independent buttons and contact-specific duplicate advisory.
- SalesResourceWritesTest exercises broad-only denial, exact grants, independent actions, bounded contact advice and account-code changes.

## Checks

| Check                | Command                                                                                                  | Real final output                                                        |
| -------------------- | -------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| Repository Pest      | `vendor/bin/pest --parallel --processes=4 --compact`                                                     | 1,214 total, 1,074 passed, 25,461 assertions, 140 skipped, result passed |
| PostgreSQL           | SalesResourceWrites, ClientShortCodeEdit, SalesResourceReads, ContactWorkbench, ContactDuplicateAdvisory | 11 passed, 259 assertions                                                |
| PG index audit       | `php artisan db:index-audit`                                                                             | Missing foreign-key indexes: 0                                           |
| TypeScript and build | `npm run types:check`, `npm run build:ssr`                                                               | exit 0                                                                   |
| PHPStan              | `vendor/bin/phpstan analyse --no-progress`                                                               | result passed, errors 0                                                  |
| Format               | `vendor/bin/pint --test`, `npx vp check`                                                                 | result passed; 1,595 files formatted, 626 lint clean                     |
| Translations         | catalogue check                                                                                          | 7,553 EN/FR keys consistent                                              |
| Boundaries           | xmod                                                                                                     | 0 refs                                                                   |
| Upgrade              | synthetic SQLite review migration                                                                        | 000063_register_sales_directory_operations DONE                          |

## Screenshots

Actual independent account and contact creator sessions in Chromium. Account-only creator sees Add account but no Add contact or import, opens the real dialog and saves a synthetic account. Contact-only creator sees Add contact, opens the real dialog with no nested Add account, selects the just-created account, enters contact details and saves. Inspected both English desktop screenshots and four French dark views at 1180 and 390 pixels; dialogs fit the viewport with dark backdrop and no forbidden nested control. The prior reader screen remains unchanged. No production records used.

## Self-review against the guide

Reuse existing shared form, dialog, table and localized design components. No unnecessary disabled actions. No new color tokens or schema outside the resource grant migration.

## Data

Concrete resource permissions registered for fresh and existing demo organizations; convenience grants are not assigned automatically. No existing account number or reference history is rewritten. No owner's database accessed, real mail or payment sent, or release deployed.

## Speed

Request snapshot reduces duplicate permission resolution; durable actions lock the current exact authority. Contact-only advisory avoids all pipeline queries. No new indexes, queue or cache.

## Questions and gaps

Pipeline/proposals lifecycle and cross-module Sales consumers remain next in the permission conversion. Old broad permissions are not authoritative for these directory actions, but cannot be deleted until their other consumers are migrated. No user decision needed.
