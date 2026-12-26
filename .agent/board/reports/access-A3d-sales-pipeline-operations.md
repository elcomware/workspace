# A3d · Sales pipeline resource operations

## What I did

Replaced broad Sales authority for pipeline creation, editing, movement/reopening, closure, import, follow-up and activity with individual resource actions. Organization-wide read is required and writes lock current permission witnesses within transactions. Staff enquiry capture checks concrete grants; public site intake remains independent. Editing a converted enquiry which changes linked contacts/accounts requires those resources' update authority. Proposal and draft-document mutations are the next distinct slice. Fixed-service ordering requires the actual source pipeline and account view plus order capabilities; an order reader gets no source backlink without pipeline view.

- Resource catalogue, explicit demo-role mapping and migration 000064.
- PipelineAuthority service shared by SalesController and LeadController. CaptureEnquiry locks staff capture authority. Ordinary movement cannot set Won through the separate stage endpoint.
- Pipeline and contacts controls reflect individual actions. A user without proposal reads cannot see proposal controls or a false "no proposal" statement.
- Duplicate advisory and fixed-order source are scoped; separate pipeline-only search cannot reveal contact-directory records.

## Checks

| Check             | Command                                                                                                                  | Real final output                                                        |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ |
| Repository Pest   | `vendor/bin/pest --parallel --processes=4 --compact`                                                                     | 1,215 total, 1,075 passed, 25,516 assertions, 140 skipped, result passed |
| PostgreSQL        | pipeline, SalesWorkflow, PublicFixedRequest, SalesPipeline, LeadImportDuplicateBudget and ContactDuplicateAdvisory tests | 21 passed, 480 assertions                                                |
| Index audit       | `php artisan db:index-audit`                                                                                             | Missing foreign-key indexes: 0                                           |
| PHPStan           | `vendor/bin/phpstan analyse --no-progress`                                                                               | result passed, errors 0                                                  |
| Pint              | `vendor/bin/pint --test`                                                                                                 | result passed                                                            |
| TypeScript/assets | `npm run types:check`, `npm run build:ssr`                                                                               | exit 0                                                                   |
| VP                | `npx vp check`                                                                                                           | 1,596 files formatted, 626 lint clean                                    |
| Catalogues        | translation check                                                                                                        | 7,565 matching EN/FR keys                                                |
| Module boundaries | xmod                                                                                                                     | 0 refs                                                                   |
| Upgrade           | scratch visual review SQLite                                                                                             | 000064_register_pipeline_operations DONE                                 |

## Screenshots

Actual synthetic browser workflow: creating a new enquiry as a creation-only user, moving it to Discovery through board drag as a movement-only user, then closing it through the real dialog as a closure-only user. Scratch database independently confirms final stage Lost. English desktop screenshots and French dark 1180/390 reopen-only detail were reviewed; no forbidden proposal/create/edit/close buttons, no horizontal overflow. The existing stored English activity descriptions are visible in French locale; a structured localized activity-event migration remains a separate follow-up rather than silently rewriting recorded history.

## Self-review against the guide

Shared styling, icons, controls and existing dialogs reused. No new color tokens. Existing native selects in Sales forms remain a separate design-system cleanup. No new permissions for nonexistent actions.

## Data

New resource operations and descriptions mapped to concrete demo baseline roles. No owner database touched. No real payment, mail, DNS or deployment. Public intake still accepts visitor requests without granting staff authority.

## Speed

The request uses the shared permission snapshot; transaction witnesses recheck actual authority. PostgreSQL import matching remains bounded: 25, 500 and 10,000 historical rows each return one matching row and hydrate zero. No new indexes or background jobs. Existing batch capture performs an authority witness per staff row; future batching may amortize these checks only while holding the same current transaction witnesses.

## Questions and gaps

Proposal creation, sharing, decline/acceptance, document drafts and other modules' broad grants are next. This is a completed pipeline slice, not completion of the entire permission replacement.
