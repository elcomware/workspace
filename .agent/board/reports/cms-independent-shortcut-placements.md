# CMS — Utility and quick-link menu placements

## Delivery

The public utility bar and side rail can now be configured independently in Menu builder. The saved relational menu items supply localized labels, order, links, visibility and icons, using the same published-target and image checks as the header and footer. A location that has never been configured retains its previous derived links; an explicitly empty publication remains empty. Back to top is still a page control, not a menu item. Old-editor requests that omit the new placements preserve already published settings. Flat placements reject nested menus. No migration is needed.

The menu builder uses the shared locale picker for all configured languages, instead of filtering the editor to English and French. New link labels for additional locales are blank until authored. Branded public routing remains English/French; an editing language with no branded route does not offer a broken View site link. Flat entries retain ordering, visibility, destination and icon controls without irrelevant nesting actions.

## Verification

Test-first: missing `menus.utility` reproduced before implementation. Final SQLite full suite: 1,052 passed, 24,568 assertions, 140 skipped. PostgreSQL targeted menu/editorial/media suite: 6 passed, 282 assertions; missing foreign-key indexes: 0. Direct tests verify draft isolation, both public languages, hidden items, invalid nested links, legacy editor omissions and intentional empty locations. An actual Chromium session with synthetic English, French and Portuguese editing locales created a utility link, authored all three labels, saved a draft, verified the public header stayed unchanged, published, and checked the English/French public links. Publishing an empty rail removed its links without removing Back to top. Desktop and 390px phone screenshots were inspected; the final phone had no horizontal overflow and zero page errors. TypeScript and SSR build passed.

## Remaining work

No live content or deployment changed. The existing branded public route support remains English and French. Other public page-editor-owned content should continue through the CMS source audit. The side rail's placement and Back to top behavior are not changed by this slice.
