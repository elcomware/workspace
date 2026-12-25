## What I did

Recovered the owner-approved Offers and pricing list, grid and editor after the cloud scratch reset. This is the reimplemented candidate, not a claim of byte-identical recovery of the lost candidate.

- `Modules/Catalogue/resources/js/Components/catalogue/OfferCatalogue.tsx`: actual scoped records, realistic assigned cover media, compact 16px titles, far-right status and view controls, accent-insensitive bilingual search, list/grid, page size and keyboard pagination, view and page URL state.
- `OfferEditorView.tsx`, `resources/js/components/design-system/CmsOfferEditor.ts` and `CMS.tsx`: shared persistence, validation and working copy, independently selected live preview, shared language meter, actual media-slot and glyph selection, history, explicit save/publish/unpublish/discard, stale and storage errors, resizable split.
- `CatalogueController.php`: only the actual configured public organisation gets canonical published offer links, using exactly the same authoritative public route policy. `PublicOfferAliasTest.php` covers locale-specific URLs and non-public scopes.
- `offers-premium.css`: token-only, compact chiseled layout, responsive table and grid, visual refinement verified. Canonical EN/FR copy uses neutral fee wording.

## Checks

| Check                  | Command                                                                              | Real final output                                                                                         |
| ---------------------- | ------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------- |
| Targeted Pest          | php vendor/bin/pest tests/Feature/Workspace/Catalogue/PublicOfferAliasTest.php       | {"tool":"pest","result":"passed","tests":7,"passed":7,"assertions":174,"duration_ms":2378}                |
| All Pest               | vendor/bin/pest --parallel                                                           | prior source checkpoint CI successful; exact final candidate CI required                                  |
| TypeScript             | npm run types:check                                                                  | exit 0                                                                                                    |
| PHPStan                | vendor/bin/phpstan analyse --memory-limit=2G                                         | not run locally; exact final hosted CI required                                                           |
| Pint                   | php vendor/bin/pint --test                                                           | {"tool":"pint","result":"passed"}                                                                         |
| Whole frontend         | npm run check                                                                        | All 1218 files are correctly formatted; no warnings or lint errors in 508 files                           |
| Module boundary        | php scripts/agent/xmod.php                                                           | 0 refs                                                                                                    |
| Tokens                 | python3 scripts/agent/tokenize.py Modules/Catalogue/resources/css/offers-premium.css | TOTAL {} dry run                                                                                          |
| Media                  | php artisan media:doctor                                                             | Media storage is healthy.                                                                                 |
| Synthetic install      | php artisan migrate --seed --force (new dedicated SQLite file)                       | exit 0, real data and media available                                                                     |
| Owner DB migration     | php artisan migrate                                                                  | not run on owner DB; no migrations added                                                                  |
| PostgreSQL index audit | php artisan db:index-audit                                                           | not run on SQLite; exact CI gate required                                                                 |
| Build                  | npm run build:ssr                                                                    | exit 0 for client and SSR                                                                                 |
| Translations           | php scripts/agent/build-translation-catalogues.php --check                           | en: 5669 translation keys; fr: 5669 translation keys; Translation catalogues are consistent.              |
| Git                    | git diff --check                                                                     | exit 0                                                                                                    |
| Browser                | node offers-recovery-browser.mjs (isolated synthetic)                                | exit 0; all 16 captures width equals scroll width, all actual rendered images loaded, zero JS page errors |

The real browser run began with 11 seeded records and nine canonical public link maps. Keyboard navigation produced page 1 (9) and page 2 (2), accent-insensitive search produced one matching offer, language meter changed 100% to 50% to 100%, preview language remained independent and splitter keyboard adjustment/reset worked. New synthetic offer was created and saved with a cover slot; reloading retained its title and image; both actual published locale URL responses were 200, then confirmed unpublish removed links and both became 404. Grid view persisted returning from the editor. No live company prices or content were changed.

## Screenshots

Synthetic browser evidence is in the durable scratch gallery `offers-final-evidence/index.html` and Offers-recovered-verification.zip. Actual list, grid and detail EN light desktop and phone, FR dark desktop/1180 (list/grid)/phone, page 2 and partial translation. This is not the complete 1440/1180/390 by both languages and both themes matrix. Evidence is actual rather than generated artwork.

## Self-review against the guide

All new CSS colors derive from tokens; actual responsive widths have no horizontal overflow. Uses shared Panel, Button, Combobox, HelpTip, SplitPane, locale picker, CMS save workflow, money/date formatter and pageItems. State and status are derived from scoped data; no pretend publication or invented cover media. Catalogue is kept separate from CMS and only the existing common editor owns persistence. The authoring preview is not a promise of public page layout; exact public links are shown only if available.

## Data

No migration, seeder, lockfile or workflow changes. Only new synthetic local SQLite and in-memory test databases used. No owner database, production data or deployment changed. Synthetic offer created, published and then hidden in scratch only.

## Speed

No additional indexes or queues. Actual published route links use the authoritative existing published collections once per request. Browse uses the scoped existing collection and client pagination, with lazy-loaded media. No new cache. Query count not measured.

## Questions and gaps

Formal full hosted CI for the final candidate is mandatory. The local SQLite evidence is not PostgreSQL index audit evidence. Arbitrary image uploads were not added since current catalogue supports the eight persisted website media slot choices. No deployment.
