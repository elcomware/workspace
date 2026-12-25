# Sales · Contacts premium review

## What I did

- Rebuilt the Contacts register as the approved compact directory with live selected-person details, a resizable account/person split, a true read-only account profile and existing server-side table/search/filter/sort/paging/CSV and lead-only bulk actions.
- Added bounded tenant-scoped account lookup and selected record reads in the Sales module. An enquiry without an explicit contact link does not inherit a person's consent or account from a matching address.
- Add contact and Add account now use their existing respective endpoints, not enquiry creation. Actual returned record identities drive selection; account-specific contact creation and nested account creation are supported. Consent is unchecked by default, existing server validation is visible and preserves entered values, and the duplicate advisory includes recorded contact addresses.
- Added an optional shared DataTable inline facet toolbar using the existing filter component. Default registers, including Proposals, retain the existing expandable filters. On phones Contacts uses the existing Filters control.
- Localized new EN/FR controls in the separate Sales Contacts catalogue. Country choices use ISO alpha-2 codes with runtime-localized names.

## Checks

| Check                                 | Command                                                                                                                                                                                | Actual result                                                                                        |
| ------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| Scoped Sales regressions (PHP 8.4.29) | `php vendor/bin/pest Modules/Sales/tests/Feature/ContactWorkbenchTest.php Modules/Sales/tests/Feature/ContactDuplicateAdvisoryTest.php Modules/Sales/tests/Feature/SalesTableTest.php` | `{"tool":"pest","result":"passed","tests":9,"passed":9,"assertions":167,"duration_ms":2592}`         |
| Whole static check                    | `php vendor/bin/phpstan analyse --memory-limit=2G`                                                                                                                                     | `{"tool":"phpstan","result":"passed","errors":0}`                                                    |
| Whole PHP format                      | `php vendor/bin/pint --test`                                                                                                                                                           | `{"tool":"pint","result":"passed"}`                                                                  |
| Client and SSR                        | `npm run build:ssr`                                                                                                                                                                    | Client and SSR built successfully                                                                    |
| TypeScript                            | `npm run types:check`                                                                                                                                                                  | `tsc --noEmit`, exit 0                                                                               |
| Whole frontend check                  | `npm run check`                                                                                                                                                                        | All 1,275 files correctly formatted; no warnings or lint errors in 538 files                         |
| Module boundary                       | `php scripts/agent/xmod.php`                                                                                                                                                           | `0 refs`                                                                                             |
| Token gate                            | `python3 scripts/agent/tokenize.py Modules/Sales/resources/css/contacts.css resources/css/design-system/table.css`                                                                     | `TOTAL {} dry run`                                                                                   |
| Translation catalogue                 | `php scripts/agent/build-translation-catalogues.php --check`                                                                                                                           | 5,805 translation keys each; `Translation catalogues are consistent.`                                |
| Media                                 | `php artisan media:doctor`                                                                                                                                                             | `Media storage is healthy.`                                                                          |
| Scratch schema                        | Fresh isolated SQLite migration and synthetic seed                                                                                                                                     | Completed; no existing development database touched                                                  |
| Full hosted CI                        | PR #390 prior backend and complete implementation checkpoints                                                                                                                          | Runs 51720739966 and 51721681694 succeeded. Exact final head requires its own hosted gate.           |
| PostgreSQL index audit                | Not run locally                                                                                                                                                                        | No local PostgreSQL service; no schema introduced. Hosted fresh PostgreSQL installation is required. |

The actual browser saved a real account with a country, generated its client number and short code, retained and corrected a server-invalid email, then saved a real standalone contact with no consent and zero enquiries. Bounded account lookup, server contact search, direct Stage filter and clear, actual recorded-address duplicate advisory, dirty dismissal, responsive split and unchanged default Proposals table were exercised. Earlier browser attempts stopped because an exact accessible locator did not match its real control, and subsequent attempts passed the actual action.

## Screenshots

The supplied Library gallery contains 52 actual app screen captures in English and French, both verified light and dark themes, at 1,440, 1,180 and 390 pixels: register, account profile, both create modals and phone filters. Following the small count-header and CSV refinements, the exact final source re-verified the selected-record CSV, server filters/search, duplicate/advisory and the unchanged Proposals register, and captured all 13 English/light views. The next-theme browser process crashed under the shared scratch resource pressure; the earlier full matrix passed without JavaScript errors or viewport overflow. Actual earlier end-to-end create and validation evidence is included separately; all records displayed are synthetic test fixtures.

## Self-review against the guide

The approved composition uses shared DataTable, Button, Panel, NativeModalFrame, Combobox, CheckboxField, PersonAvatar, SplitPane and ResizeGrip. Dense table rows and direct desktop facets, selected row state, readable modal fields, explicit validation and app-owned dirty dismissal were checked visually. At narrower widths the workspace stacks without viewport overflow. The server directory retains its existing address ranking semantics. Export continues to support selection/current loaded rows, not an invented full server export.

## Data

No migrations or seeders were changed. Only a new scratch SQLite database and synthetic test records were created for the browser review. No production, owner database, workflow or lockfile changes. The server existing authorizations and account creation numbering rules remain in control.

## Speed

Directory remains server-paged. Account lookup returns at most 20 matches per page and searches the actual account name or short code. The selected profile is fetched individually with tenant boundaries, explicit related counts and bounded previews rather than loading the entire Sales dashboard through a contact ID. Existing table query-budget regressions passed. No production speed benchmark claimed.

## Questions and gaps

Account/contact edit, delete, merge and consent changes are outside the existing APIs and were not invented. Account profiles show the bounded latest related records and explicit counts; the existing directory remains the way to browse other contacts. Production deployment is not part of this review.
