# T14 · Bounded staff Support inbox

## Delivered

Default native support inbox now uses server-selected pages of ten tickets and global filtered counts. Search by reference, title, text, reply, client/project; status and assignee filters; selected older deep link lands on correct page. Read marks limited to those ticket IDs, list rows contain at most a 180-character summary, full replies for exactly the selected ticket only. Previously saved explicit table URLs retain their server-mode filters/sort/page. Team member actions remain unchanged; polling includes native paging/count state. Translated the support controls and staff reply toolbar, preserving canonical values for writes.

## Verification

Initial failing test confirmed unbounded response (25 returned; expected 10). Synthetic SQLite 25/500: query count 22/22, partial response bytes 8337/8296, one selected reply materialized. Actual PostgreSQL scoped 25/500 matched these query and byte counts. Final SQLite 2 tests/68 assertions including cross-tenant deep-link and search rejection, other tenant 404. PHPStan scoped zero. Actual Chromium 1440 and 390: next page, server search by old reply, existing old-ticket deep link, localized reference search, no horizontal overflow or JS exceptions. Whole TypeScript and SSR pass, whole vp check pending final.

## Boundary

This bounds inbox ticket list fanout and query/payload growth, not the selected individual conversation's own entire reply history; selected-thread pagination is remaining follow-up. No production data or schema changes, no new cross-module dependencies. Whole repository tests and exact CI required before merge. Independent review required.

### Independent review correction

Malformed numeric `open` values outside positive signed integer range now fall back to normal inbox without querying PostgreSQL BIGINT with overflow; added oversized deep-link regression. Search input has 180-character bound and normalized debounced value to avoid redundant requests. Final SQLite targeted 2/71, scoped PHPStan0, whole TypeScript/SSR. Full stable mixed SQLite suite (before final oversized guard) passed 472, 17 skipped, 9021 assertions; no failures. Final CI will use exact branch.

### Hosted check and foreign-key audit

Initial hosted PHPStan rejected an unresolved collection generic in the test; the test now explicitly verifies the JSON rows are an array and counts replies directly. No behavior change. Added separate additive composite indexes for the existing Slack test receipt's actor and connection foreign keys. Fresh disposable PostgreSQL migration + `db:index-audit`: `Missing foreign-key indexes: 0`. No existing migration edited. Exact hosted rerun pending.
