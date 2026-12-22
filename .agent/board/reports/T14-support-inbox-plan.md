# T14 · Bounded staff Support inbox

## Why

The default inbox currently gets every organization ticket plus all replies, all read marks, and does status, assignee and search filtering in the browser. A naïve default call to the table paginator would silently clip the search, status counts and deep links to a single page. Keep server-mode saved table URLs intact.

## Implementation order

1. Add PostgreSQL fixture regression before implementation: organization with 20 then 500 tickets plus substantial replies and an outsider tenant. Compare query count, response bytes, bounded returned summary count, accurate global per-status counts, `open` deep link older than first page and search by reference/title/body/reply/project/client. Test same scope on EN/FR and with authorized owner/membership. Keep all fake seed data isolated.
2. Query a bounded server page of inbox summaries (stable updated time + ID, tenant scoped), with existing status/assigned/project/search semantics enforced before page; status counts from filtered full set, not page. Read marks only selected IDs. Keep legacy `table` contract exact and reference search.
3. Load exact selected thread by scoped ID when requested; avoid eager full bodies/replies for every list item; preserve open selection, current actor access, internal note visibility and unread behavior. No suggestion to alter tickets or financial data to improve counts. Cap thread reply page or document its remaining bound separately.
4. Move search/segment/navigation from local router push to server state; debounce query, avoid duplicate fetches, reset page on filter changes, preserve selection where applicable. Compact v11 controls (no extra sidebar), same colors/type, concise EN/FR, light/dark, phone. Browser check search, filters, deep link and reply/read actual flows, no overflow. Measure response bytes and queries 20→500; exact full CI and review. No changes to workflows or lock files.

T02b numbering source already merged; the readiness matrix remains stale. Separate missing legacy-client short-code editor: narrow manager-only update before any allocated project references, validate existing ClientShortCode, serialize with org lock, no historical rewrite or bulk migration.
