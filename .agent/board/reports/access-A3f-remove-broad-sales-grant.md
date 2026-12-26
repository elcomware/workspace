# A3f · Remove superseded Sales authority

## What I did

Removed the old module-wide Sales permission from active catalogue, bootstrap and runtime. Marketing/Strategy and Media now check the actual proposal-read capability for Sales information; HubSpot company preview uses account-read authority alongside its own integration permission. The internal buyer claim service uses independent preparation, pending-claim revocation and binding revocation operations checked against exact current actor and source permissions. It rechecks the issuer at redemption. No live claim route, provider interaction or customer data was introduced.

Migration 000066 registers the real claim operations, then removes the previous broad Sales permission and its obsolete role/individual grant references. Earlier conversion migrations already mapped the actual Sales operations. Existing business records, accounts and audit history are not deleted. Fresh organizations receive concrete baseline operations, not broad aliases.

## Checks

| Check                                     | Command                                              | Real final output                                                                                                                    |
| ----------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Whole repository                          | `vendor/bin/pest --parallel --processes=4 --compact` | 1,217 total, 1,077 passed, 25,577 assertions, 140 skipped, result passed                                                             |
| PG resource/claims/checkout/HubSpot tests | targeted suite                                       | 32 passed, 503 assertions                                                                                                            |
| PG index audit                            | `php artisan db:index-audit`                         | Missing foreign-key indexes: 0                                                                                                       |
| Fresh PostgreSQL                          | scratch elcomware_freshcheck, migrate:fresh --seed   | seed completed, existing Reporting no-seeder warning; obsolete Sales permissions 0, canonical Sales permissions 41                   |
| Upgrade                                   | disposable visual SQLite                             | migration 000066 DONE; obsolete Sales grant 0, canonical Sales permissions 41; existing 3 enquiries, 1 proposal, 1 contract retained |
| Types/assets                              | types:check and build:ssr                            | exit 0                                                                                                                               |
| PHPStan/Pint                              | repository checks                                    | passed; PHPStan errors 0                                                                                                             |
| VP                                        | check                                                | 1,598 files correctly formatted, 626 lint clean                                                                                      |
| Locales                                   | translation check                                    | 7,591 matching keys                                                                                                                  |
| Boundaries                                | xmod                                                 | 0 refs                                                                                                                               |
| Resource/navigation                       | Node tests                                           | 12 passed, 0 failed                                                                                                                  |

## Screenshots

Actual role workbench in English desktop and French dark mobile: selected the exact buyer claim issue operation, verified no obsolete Sales permission in the role controls. Existing synthetic records remain intact. The growing set of operation columns now compresses some captions in the grid; the next shared matrix layout improvement will keep every actual action readable without unnecessary empty cells.

## Self-review against the guide

No obsolete Sales permission in active code, seed catalogue or active database, and no runtime compatibility path. Historical migration/test input is retained only to verify upgrade removal. Other modules' broad permissions still exist and must be migrated, rather than renamed or hidden. No claim of entire authorization cleanup.

## Data

Migration 000066; scratch upgrade and fresh PG install checked separately. Exact permissions only were removed, never the user's business records or database. No live HubSpot call, customer notification, payment, DNS or deployment.

## Speed

Retain current request-level access checks, per-operation transaction witnesses and bounded claim lookups. No extra indexes/caches/queues. Existing query paths not materially expanded.

## Questions and gaps

Finish the remaining module resource permissions and replace the obsolete-role matrix section after every remaining broad permission is truly removed. Improve the shared matrix layout now that actions are no longer a small fixed set.
