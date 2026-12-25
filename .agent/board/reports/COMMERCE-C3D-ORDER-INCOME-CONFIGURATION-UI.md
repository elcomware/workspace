# C3d · Reviewed commercial income configuration

## What I did

Added the Finance > Invoices contextual Order income mappings workspace. It creates explicit mappings from an actual accepted commercial order, with reviewed fiscal facts, existing eligible receivable/revenue/tax accounts, and an independent named reviewer. Older generic service mappings remain readable, not editable through this workspace. Approval or revocation does not issue invoices, post journals or enable payments.

- Register, configured scope and access: `Modules/Finance/app/Http/Controllers/OrderIncomeConfigurationController.php`, `FinanceController.php`, `Modules/Finance/app/Services/OrderIncomeConfigurationRegister.php`, `FinanceSection.php`, `Modules/Finance/routes/web.php`.
- Canonical protected review and exact reviewed fiscal binding: `Modules/Finance/app/Services/OrderReceivablePolicies.php`.
- Bounded accepted-order selectors: `app/Contracts/Sales/AcceptedOrderChoices.php`, `NullAcceptedOrderChoices.php`, `Modules/Sales/app/Services/Contracts/SalesAcceptedOrderChoices.php`.
- Responsive register, compact form, protected review and revoke dialogs, contextual back: `Modules/Finance/resources/js/Components/finance/OrderIncomeMappings.tsx`, `InvoicesSection.tsx`, `FinanceFrame.tsx`, `Modules/Finance/resources/js/Pages/finance/invoices.tsx`, `Modules/Finance/resources/css/order-income-mappings.css`.
- English and French are defined in the canonical finance catalogues and their generated locale outputs.
- Red/green coverage: `tests/Feature/Workspace/Finance/OrderIncomeConfigurationUiTest.php`; initial test red was the missing route (404), then actual explicit scope, permissions, tax binding and rejection/review tested on PostgreSQL.

## Checks

Checkpoint hosted CI: [run 51740973771](https://github.com/elcomware/workspace/actions/runs/51740973771), exact source head `3f6860cf5a1e68e4fb3f6119be12a1792e07ca95`. Final compact form and report are subsequent changes; repeat hosted CI on the final head is required before integration. Local restored verification of the final form used the unchanged PHP source.

| Check                                          | Command                                                           | Real final output line                                                                                       |
| ---------------------------------------------- | ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Pest whole (checkpoint hosted)                 | `vendor/bin/pest --parallel`                                      | 75 skipped, 965 passed (21457 assertions)                                                                    |
| Targeted real PostgreSQL local                 | `vendor/bin/pest` on UI and canonical receivable tests            | `{"tool":"pest","result":"passed","tests":8,"passed":8,"assertions":176,"duration_ms":7909}`                 |
| TypeScript local final form                    | `npm run types:check`                                             | Exit 0                                                                                                       |
| PHPStan whole (checkpoint hosted)              | `vendor/bin/phpstan analyse --memory-limit=2G`                    | [OK] No errors                                                                                               |
| Pint whole (checkpoint hosted)                 | `vendor/bin/pint --test`                                          | PASS 2101 files                                                                                              |
| Vite Plus local final form                     | `npm run check`                                                   | All 1363 files are correctly formatted; Found no warnings or lint errors in 563 files                        |
| Module boundaries (checkpoint hosted)          | `php scripts/agent/xmod.php`                                      | 0 refs                                                                                                       |
| Tokens (checkpoint hosted)                     | `python3 scripts/agent/tokenize.py`                               | TOTAL {} dry run                                                                                             |
| Media doctor (checkpoint hosted fresh install) | `php artisan media:doctor`                                        | Media storage is healthy.                                                                                    |
| Fresh scratch schema                           | `php artisan migrate:fresh --seed` on `elcomware_freshcheck` only | Local fixture and application started after verified fresh install; hosted fresh PostgreSQL job step success |
| Development migration                          | `php artisan migrate` on owner database                           | Not run; no migrations added and owner database untouched                                                    |
| Index audit local PostgreSQL                   | `php artisan db:index-audit`                                      | Missing foreign-key indexes: 0                                                                               |
| Browser                                        | Real local Laravel SSR build and Playwright workflow              | 75 captures; FAILURES 0 errors []; submit 201, review 200, revoke 200                                        |

## Screenshots

`storage/agent-review/order-income-mappings/index.html` accompanies the independently delivered verification gallery. The 75 actual browser captures cover the legacy register, compact selected-order form, pending register, protected reviewer decision, approved register and revoke dialog, plus actual transitions. Each initial screen has English/French, light/dark, widths 1440/1180/390, and scroll overflow checks. The restored browser run supersedes earlier transient captures lost on cloud reset. All contact sheets inspected; forms use full readable actions and no horizontal overflow. At phone width 390, the French dark form submit button ends at approximately y=798 in an 844px viewport. The gallery retains original screenshots and actual browser/test logs, not raster concepts.

## Self-review against the guide

The new workspace uses the existing Finance shell, compact contextual action, chiseled surfaces, responsive semantic controls, real shared Dialog/Combobox, darkened backdrop, canonical translated labels and locale dates. The register intentionally leaves spare space for absent data rather than adding filler. Account names and order names are authored business data; they remain verbatim rather than being translated by UI code. Existing shell conventions were not rewritten. No observed clipping or horizontal overflow in the final browser matrix. Explicit review facts retain full exact version IDs and reviewed tax dates; short labels are used elsewhere.

## Data

No migrations or seeders modified. All writable verification was in separately created synthetic PostgreSQL databases `elcomware_freshcheck` and `c3d_income_tests`; no access to owner or production data. Approved legacy mapping remained approved, and the new synthetic digital/template mapping was revoked after independent approval. Final DB result showed zero journal, payment and invoice side effects for both rows. Existing receivable/payment enablement remained off.

## Speed

No new indexes, queues or cache. Register page size is bounded, references loaded in batched projections rather than per-row fetches; account and reviewer choices are bounded server searches, not full membership collections. Accepted-order resolution uses bounded existing lookup with seller/currency constraint; current tax activation candidates are bounded by the known treatments. Exact page-level SQL query counts were not instrumented, so no numeric performance guarantee is claimed. Existing indexes remained complete on the fresh PostgreSQL schema.

## Questions and gaps

No accounting codes, tax rates or seller identities are supplied by the application. An authorized accountant must configure and independently review actual eligible accounts and fiscal policies. This task does not activate operational issuing, ledger posting, checkout or payment. The final combined branch must pass exact hosted CI before integration; neither production nor staging was deployed.
