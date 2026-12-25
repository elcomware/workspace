# Commerce C7 · Public catalogue and detail

## What I did

Added premium, responsive public catalogue and detail pages backed by the existing versioned publications. Explicit editorial classification never enables purchase, checkout, entitlements or downloads.

- `app/Contracts/Catalogue/PublicProductCategory.php`, `Modules/Catalogue/app/Http/Controllers/OfferEntryController.php`, `Modules/Catalogue/app/Services/OfferEntries.php`: five opt-in published categories; existing records without a category remain service offers. The existing draft/publish/version rules and purchase-policy guard remain intact.
- `Modules/Catalogue/resources/js/Components/catalogue/OfferEditorView.tsx`: shared category selector and preview, published only through existing authorized workflow.
- `app/Support/PublicCatalogue.php`, `app/Http/Controllers/WebsiteController.php`: share a safe, localised published presentation; use the already-required feed once per request. Exclude ambiguous or unbound aliases, missing translations and unrecognised media/category values. A missing price is a quote, not zero.
- `resources/js/pages/site/products.tsx`, `resources/js/pages/site/offer.tsx`, `resources/js/pages/site/components/{ProductCover,DevelopmentProducts}.tsx`, `resources/css/site/catalogue.css`: category/search/price controls, grid/list, meaningful real image slots, offer scope/inclusions, attributed request and planner links, honest empty states, existing development tool anchors and links. Shared dropdowns make mobile compact.
- `app/Support/PublicSiteRoutes.php`, `app/Support/PublicSiteTranslations.php`, domain EN/FR translations and generated catalogues: canonical route, sitemap and interface labels. Existing public paths remain stable.
- `tests/Feature/Workspace/Catalogue/PublicProductCatalogueTest.php`, `tests/Feature/Workspace/PublicSiteTranslationTransferTest.php` and `scripts/agent/public-product-catalogue.test.mjs`: publish/draft/version lifecycle, alias/locale scope, price/category visibility, translation coverage and pure filters.

## Checks

| Check                                   | Command                                                                                                                                                    | Real final output line                                                                                                          |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| Full SQLite tests (synthetic, isolated) | `APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/pest --compact`                                                                      | `{"tool":"pest","result":"passed","tests":883,"passed":857,"assertions":19836,"duration_ms":200664,"skipped":26}`               |
| Focused tests                           | `vendor/bin/pest tests/Feature/Workspace/PublicSiteTranslationTransferTest.php tests/Feature/Workspace/Catalogue/PublicProductCatalogueTest.php --compact` | `{"tool":"pest","result":"passed","tests":15,"passed":15,"assertions":239,"duration_ms":2389}`                                  |
| Types                                   | `npm run types:check`                                                                                                                                      | `tsc --noEmit`, exit 0                                                                                                          |
| Static analysis                         | `vendor/bin/phpstan analyse --memory-limit=2G`                                                                                                             | `[OK] No errors`                                                                                                                |
| PHP style                               | `vendor/bin/pint --test`                                                                                                                                   | `{"tool":"pint","result":"passed"}`                                                                                             |
| Frontend                                | `npm run check`                                                                                                                                            | `pass: All 1296 files are correctly formatted`; `pass: Found no warnings or lint errors in 548 files`                           |
| Module refs                             | `php scripts/agent/xmod.php`                                                                                                                               | `0 refs`                                                                                                                        |
| Design tokens                           | `python3 scripts/agent/tokenize.py resources/css/site/catalogue.css`                                                                                       | `TOTAL {} dry run`                                                                                                              |
| Media                                   | `php artisan media:doctor`                                                                                                                                 | `Media storage is healthy.`                                                                                                     |
| Fresh scratch install                   | `php artisan migrate --seed --force`                                                                                                                       | Completed on a new isolated SQLite fixture; no reset of an existing database.                                                   |
| Owner database                          | `php artisan migrate`                                                                                                                                      | Not run; no migrations added and no access intended.                                                                            |
| PostgreSQL index audit                  | `php artisan db:index-audit`                                                                                                                               | Not run locally; PostgreSQL gate requires hosted CI.                                                                            |
| Node filters                            | `node --test scripts/agent/public-product-catalogue.test.mjs`                                                                                              | `pass 2; fail 0`                                                                                                                |
| Browser assets                          | `npm run build:ssr`                                                                                                                                        | `✓ built in 2.84s` (SSR), exit 0                                                                                                |
| Browser                                 | Chromium against the actual synthetic Laravel app                                                                                                          | Public matrix `FAILURES 0`; all 36 tested screens had overflow 0, errors [], matching themes. Staff matrix 12 screens likewise. |

The first hosted checkpoint failed only on Node test lint (unawaited promises). The initial local full suite also caught three exact translation inventory changes; those were corrected with expanded catalogue coverage and the final whole suite passed. The corrected whole frontend check includes the revised mobile control and report. Hosted exact final gate will be tracked on PR #403; never infer PostgreSQL green from local SQLite.

## Screenshots

`storage/agent-review/c7/index.html` (untracked local gallery, no synthetic data in Git).
Evidence archive: `C7-Public-Catalogue-Browser-Evidence.zip`, supplied to the owner separately.

Fifty original captures: public catalogue, detail, and filtered Training plus staff editor, each across EN/FR, light/dark, 1440/1180/390; additional list and actual selected category. The browser selected Training in the existing fixture's authorized editor and published it; category then returned exactly one item in both languages. No seed change. Tested search (one match), quote empty state, mobile category control (one match), original enquiry URL and navigation. Inspected every matrix screenshot; compacted the initial mobile category list and replaced native price selection with the shared accessible Combobox.

## Self-review against the guide

- 03: cream/dark surfaces, actual existing named editorial media and icons, existing shell/brand/rails, shared dropdown controls. Mobile narrower display has category selector rather than all seven rows; desktop retains category rail.
- 04: canonical EN/FR domain keys, localized actual authored copy, concise labels and localized money. Dynamic category labels are explicitly checked in both languages.
- 05: published-only, unique bound aliases, no private data or prices/availability invented, unchanged authorization and purchase policy. The list is limited to actual existing published content. No new dependencies or schema.

## Data

No migrations, seeders or owner databases changed. The new optional category lives inside existing versioned offer content. A fresh synthetic SQLite fixture was migrated/seeded without reset, and one existing training offer was classified/published there during browser verification. No test DB or fixture was committed.

## Speed

No indexes, queue or new cache. The catalogue reuses the same public feed once per request, tested with the existing PublishedOffers boundary's exactly one bulk invocation per request (two distinct requests asserted twice). No per-item DB calls. Filtering and fixed category counts run on the slim client projection; existing named image slots use the site's established responsive image handling. New SQL query counts and network benchmarks are not asserted. Existing once-only public translations remain versioned.

## Questions and gaps

The organisation must supply and approve genuine product content and imagery before publication; existing legacy services are not reclassified by guessing. Published fees remain indicative and the CTA remains an enquiry. Checkout, paid fulfilment and product downloads require their separate commerce lanes. The local PostgreSQL index audit and owner DB migration were not run. Native ARM deployment, production site switch and live provider operations are not in this lane.
