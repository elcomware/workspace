# C1b.2 · Canonical verified-buyer order

## What I did

- Added an origin discriminator on the same canonical Sales order and line. Existing staff requests retain their actor and transition rules; verified digital orders have a positive approved exact total, direct buyer acceptance and no dummy staff member.
- Added a dedicated seller-scoped verified-user buyer association with tenant-composite account/contact keys. The initial account is never chosen by matching email. A new consent after current email verification can reuse only that association; older intent and order evidence are retained. Buyer deletion leaves accounting history, not buyer access. Purchase consent is not marketing consent.
- Introduced internal DigitalOrderAcceptance. It checks the current authenticated external user and the locked Portal intent, revalidates the current locked offer and seller and exact v1 fingerprint, freezes the delivery facts, and marks the intent consumed within the same transaction. Exact replay returns the same order; stale, wrong, expired or changed identity is refused. Failed consumption rolls back account, contact and order.
- AcceptedOrders uses the canonical ID and immutable invoice facts. AcceptedDigitalOrders additionally verifies the historical delivery pin and buyer association; it is not buyer access or payment authorization.
- Added origin filter and read-only verified buyer detail to the existing staff Orders register. Its digital detail omits internal intent reference/fingerprint. Amounts stay legible on desktop and phone. No public route is introduced.

## Checks

| Check                            | Command / verification                                                   | Real final output                                             |
| -------------------------------- | ------------------------------------------------------------------------ | ------------------------------------------------------------- |
| SQLite targeted                  | Sales order and digital acceptance, Portal intent, fingerprint           | 17 passed, 207 assertions; one PG-only test skipped           |
| PostgreSQL 17.12 targeted        | Same tests, isolated UTF8 elcomware_freshcheck                           | 18 passed, 213 assertions                                     |
| Index audit                      | php artisan db:index-audit                                               | Missing foreign-key indexes: 0                                |
| Whole PHP static                 | vendor/bin/phpstan analyse --memory-limit=2G                             | Passed, errors 0                                              |
| Whole PHP formatting             | vendor/bin/pint --test                                                   | Passed                                                        |
| Whole frontend                   | npm run check                                                            | 1316 files formatted, no warnings or lint errors in 551 files |
| Build                            | npm run build:ssr                                                        | Client built 4.21s; SSR built 2.85s                           |
| Module isolation                 | php scripts/agent/xmod.php                                               | 0 refs                                                        |
| CSS tokens                       | python3 scripts/agent/tokenize.py Modules/Sales/resources/css/orders.css | TOTAL {} dry run                                              |
| Locale generation                | php scripts/agent/build-translation-catalogues.php --write               | en 6040, fr 6040; consistent                                  |
| Hosted full test/type/fresh seed | Exact PR head                                                            | pending                                                       |

## Screenshots

Actual isolated application with a real checked private-release policy, authenticated synthetic external buyer consent and canonical accepted order. Staff register 1440/1180 English light and 390 French dark; no page errors or horizontal document overflow. Desktop currency values do not wrap; phone cards retain total. No internal intent reference or staff transition actions shown. Evidence retained separately.

## Self-review against the guide

Shared table filtering, panel, buttons and money/date formatters retained. No invented price or payment status. No new payment, entitlement, public signup, mail, provider or checkout route.

## Data

One additive migration; historical fixed requests keep their original IDs, actor, order lines and amounts. PostgreSQL verifies invalid digital staff actor/state and cross-origin line foreign key refusal; empty digital downgrade preserves existing fixed order and line while populated digital rollback is refused. Real user data was not read, changed or migrated; isolated PostgreSQL scratch was destroyed after proof. Previous release rollback retains the forward database and must not assume support for newly accepted digital orders.

## Speed

Current offer and seller locked for acceptance inside the same transaction. Existing organization-level order lock and unique request identity serialize consumption, with bounded staff register query and indexes on composite foreign keys. No payment network call, email, queue or file hash stream. Current eligibility must be separately checked again before payment or fulfillment.

## Questions and gaps

The verified buyer owns no staff role/project grant. This internal acceptance foundation is not a publicly available digital checkout. Buyer presentation/access, invoice/settlement authorization, payment review, entitlements and hosted provider enablement remain gated. No live configuration, order or financial activity.
