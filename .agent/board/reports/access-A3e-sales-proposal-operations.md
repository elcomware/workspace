# A3e · Independent proposal lifecycle permissions

## What I did

Removed the broad Sales management capability from runtime Sales controllers, services and frontend. Proposal create, revise, share, decline, accept, draft and export are separately authorized. Creation requires source pipeline visibility; existing proposal revisions use proposal authority. Shared buyer acceptance is recorded by a staff action with the current exact grant; the domain checks current shared state, validity and closed leads under lock before signing a contract. A proposal-only reader sees legitimate agreement scope and derived allowed project entry stages, not the private lead brief. No View enquiry, print, revision, share, decline or accept control appears without its actual capability. Outreach and proposal branded drafts require their matching Sales resource and the existing Document Studio permission, to be converted when that module is migrated.

- Generalized the shared transactional SalesResourceAuthority and deleted the superseded narrow helper.
- Proposal action, controllers, catalogue migration 000065 and compact translated operation labels.
- Removed the former blanket canManage UI prop across all Sales screens.
- Proposal decision wording identifies staff recording a buyer's confirmed decision, not impersonating the buyer; document footer now reflects actual status.

## Checks

| Check                  | Command                                                                                                              | Real final output                                                        |
| ---------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| Whole repository       | `vendor/bin/pest --parallel --processes=4 --compact`                                                                 | 1,216 total, 1,076 passed, 25,570 assertions, 140 skipped, result passed |
| PG resource tests      | SalesProposalResourceOperations, SalesResourceReads, SalesWorkflow, PublicFixedRequest, SalesPipeline, SalesDelivery | 16 passed, 568 assertions                                                |
| Index audit            | `php artisan db:index-audit`                                                                                         | Missing foreign-key indexes: 0                                           |
| TypeScript and SSR     | `npm run types:check`, `npm run build:ssr`                                                                           | exit 0, including final status-aware footer                              |
| PHPStan                | `vendor/bin/phpstan analyse --no-progress`                                                                           | result passed, errors 0                                                  |
| Pint                   | `vendor/bin/pint --test`                                                                                             | result passed                                                            |
| VP                     | `npx vp check`                                                                                                       | 1,597 files formatted, 626 lint clean before final formatted footer      |
| Translation catalogues | translation catalogue check/update                                                                                   | 7,586 consistent EN/FR keys                                              |
| Module boundaries      | xmod                                                                                                                 | 0 refs                                                                   |
| Resource/navigation    | Node tests                                                                                                           | 12 passed, 0 failed                                                      |
| Upgrade                | scratch visual review SQLite                                                                                         | migration 000065 DONE                                                    |

## Screenshots

Actual authenticated synthetic browser sessions for proposal-only reader, sharing operator and acceptance operator. A draft was shared and accepted by different delegated users, with no unrelated write controls. Independent scratch database confirms accepted state, one contract and one project. English desktop screenshots and French dark 1180/390 accepted proposal reviewed. The final browser checks caught a forbidden source link and derived stage choices using a redacted service; both corrected.

## Self-review against the guide

Existing document, review, shared tabs and localized design controls maintained. No new raw colors or unrelated layout. The final footer is status-aware; no draft disclaimer on an accepted record.

## Data

Added migration 000065 for exact proposal operations. No live account, production database, payment, external mail, DNS or deployment touched. Historical broad-code mapping is for transitional demo roles only; Sales runtime no longer consumes it.

## Speed

Request-scoped authority and transactional witness reused. Proposal-only projection still avoids unrelated lead history; allowed entry stages are computed from the true server-side source and only the derived allowed stages are returned. No new index, queue or cache.

## Questions and gaps

Remaining uses of broad Sales grants in Marketing, Strategy, Media, HubSpot and buyer identity preparation must be migrated before removing the obsolete grant records from bootstrap/database. Document Studio authority is still its own existing check until that module migration. This is not yet the all-module canonical-only release.
