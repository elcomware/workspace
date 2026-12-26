# CMS public navigation source

## What I did

- Branded website receives the complete published menu hierarchy from Publishing, scoped to site and enabled locale; header, footer, CTA, utility and shortcut labels/order/links/icons render the publication, not hard-coded overlays. Default navigation only applies before the first publication, never after an intentional empty publication.
- Fixed nested deletion in SaveMenuBuilder: use actual model IDs, not reindexed Eloquent collection keys. Cyclic malformed data fails rather than looping.
- Generic public renderer also excludes hidden nodes and descendants and invalid/unpublished route targets.

## Checks

- Full SQLite Pest: {"tool":"pest","result":"passed","tests":1180,"passed":1040,"assertions":24034,"skipped":140}
- Isolated PostgreSQL targeted publication and workflow tests: 5 passed, 164 assertions; Missing foreign-key indexes: 0.
- PHPStan: {"tool":"phpstan","result":"passed","errors":0}
- Pint: {"tool":"pint","result":"passed"}
- TypeScript and SSR build: exit 0. VP: all 1548 files formatted; no warnings or lint errors in 615 files.
- Module boundary: 0 refs. Tokens: TOTAL {} dry run.
- Owner database untouched. Hosted CI is the remaining whole-repo release gate.

## Screenshots

Private synthetic browser fixture: storage/agent-review/cms-public-menu-fix. Initial and republished states, English and French, desktop 1586 and phone 390: eight real browser cases pass. Actual CMS save/publish action, not a frontend prop mock. Checked labels, order, nested destination, utility and footer/CTA, no page errors. No screenshot committed.

## Self-review against the guide

Preserved established bilingual layout, menu illustration, locale and theme controls; fixed only publication source. Existing supported branded languages EN/FR remain unchanged.

## Data

No migrations, seeders or production data changes. Synthetic isolated PostgreSQL schema only.

## Speed

Bounded queries for enabled locales, published menus, items and referenced routes. No per-node database lookups. No new cache or indexes.

## Questions and gaps

Separately audit editorial services/case studies/articles and home sections where bundled authored content still takes precedence. No production content import or deployment was performed.
