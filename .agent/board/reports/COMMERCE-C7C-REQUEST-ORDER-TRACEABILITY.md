# C7c · Fixed request to staff order traceability

## What I did

- `RequestOrderFromFixedRequest` creates a canonical **requested** order only from a genuine fixed service request with matching current reviewed snapshot, a Sales manager and an explicitly selected existing active CRM account. The source link, locks and transaction make repeated submissions return the same order, not another order. No buyer acceptance, payment, invoice or account creation occurs.
- `FixedRequestOrderSource` provides the selected lead state and direct order backlink without list hydration. Stale reviewed offers require a new request, and closed enquiries require reopening. A linked source remains visible after policy changes.
- `ConvertEnquiryToOpportunity` preserves the exact existing active linked account; conflicting/inactive associations fail closed rather than creating or reassigning an account. Existing unrelated conversion is unchanged.
- New shared modal in `Components/fixed-request-order.tsx`, reviewed source action in `lead-detail.tsx`, source backlink in `Pages/sales/orders.tsx`, and eight canonical EN/FR translation entries. The order origin display/filter from current main remains untouched in meaning.

## Checks

The source checkpoint `02f270e6` passed GitHub CI [51733333958](https://github.com/elcomware/workspace/actions/runs/51733333958), including PostgreSQL. These are actual outputs for that checkpoint; the subsequent main union requires its own exact CI.

| Check                   | Command                                                                                    | Real final output                                                                |
| ----------------------- | ------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------- |
| Tests                   | hosted `vendor/bin/pest --parallel`                                                        | 912 passed (20661 assertions), 42 skipped                                        |
| Targeted SQLite         | Pest PublicFixedRequest / SalesOrder / SalesWorkflow / PublicSiteTranslationTransfer tests | 28 passed (520 assertions)                                                       |
| Whole SQLite            | `vendor/bin/pest --compact` (isolated in-memory test DB)                                   | 912 passed, 42 skipped, 20661 assertions; exit 0                                 |
| Types                   | `npm run types:check`                                                                      | exit 0                                                                           |
| PHPStan                 | `vendor/bin/phpstan analyse --memory-limit=2G --debug`                                     | `{"tool":"phpstan","result":"passed","errors":0}`                                |
| Pint                    | `vendor/bin/pint --test`                                                                   | `{"tool":"pint","result":"passed"}`                                              |
| Frontend                | `npm run check`                                                                            | All 1327 files correctly formatted; no warnings or lint errors in 555 files      |
| Module boundary         | `php scripts/agent/xmod.php`                                                               | `0 refs`                                                                         |
| Tokens                  | `python3 scripts/agent/tokenize.py`                                                        | `TOTAL {} dry run` (no new CSS)                                                  |
| Media                   | `php artisan media:doctor`                                                                 | `Media storage is healthy.`                                                      |
| Fresh install           | hosted PostgreSQL migrations and seeders                                                   | successful step, `Media storage is healthy.`                                     |
| Existing-schema upgrade | guarded synthetic SQLite companion DB                                                      | `2026_12_26_000320_create_sales_order_enquiry_sources ... DONE`                  |
| Index audit             | independent PostgreSQL `db:index-audit`                                                    | Not run locally; both FK column pairs correspond exactly to primary/unique index |

## Screenshots

`storage/agent-review/c7c/index.html` (gallery supplied separately). 50 actual Chromium captures: four selected lead/modal/order/backlink states in EN/FR, light/dark, 1440/1180/390, plus actual French dark phone order creation and stale lead. Matrix output `FAILURES 0 errors []`, zero horizontal overflow. Guest submissions returned 201; staff created the order through the modal. Two-way navigation retained the exact order. Synthetic database verified one link, order status `requested`, existing account, `accepted_at` null. Republish then produced a stale state without order creation control. All screenshot sheets visually reviewed, including full-size French phone modal.

## Self-review against the guide

- 03: existing shell and shared chiselled dialog/buttons/combobox, concise labels, dark scrim, selected lead only. No new native controls.
- 04: no new hard-coded bilingual branches. Reviewed bilingual contents remain authored, exact reviewed decimal amounts are locale formatted.
- 05: source lookup tenant-qualified; explicit Sales permission, no client-facing or read-only staff shortcut. Canonical account and order checks, transactional rollback on mismatch, immutable source history and no financial effect.

## Data

One additive source association history table; no seeders changed. Composite primary key serves tenant/enquiry; unique tenant/order also prevents multiple source associations; composite FKs reject cross-tenant links. Existing orders remain unchanged. Rollback deliberately refuses to discard populated source history. Real/local owner and production databases were not touched; scratch-only fixtures and CI PostgreSQL used.

## Speed

No new queues, cache or list N+1. Frozen source and policy comparison occur only for a single selected lead, with single indexed source/order link lookup; backlink resolves only selected order. No change to broad order or Sales pipeline list query. Exact whole-app performance baseline not measured in this slice.

## Questions and gaps

An approved current fixed-service offer is required on first conversion. Policy staleness is not overridden. Existing account has to be chosen or preserved, no guessed identity. No payment/acceptance/confirmation shortcut. Existing staff canonical order confirmation and evidence paths remain separate. The main union requires exact final CI, not merely the earlier checkpoint result. No deployment or live checkout enabled.
