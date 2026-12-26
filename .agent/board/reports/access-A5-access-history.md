# A5 — Access change history

## Delivery

The role and assignment workbenches now have attached History tabs, available only when the viewer has both the corresponding organisation-wide resource view permission and the existing organisation-wide audit permission. Each history request rechecks both permissions and the selected record's organisation. History is loaded only when opened, 20 items per page, with previous/next controls and cancellation when the selected record changes. An additive audit record index supports the ordered lookup. The response includes only the relevant event, reviewer name, time, counts of changes and recorded canonical permission-update reason; it does not return request identifiers or arbitrary audit JSON. Old events without a recorded reason do not acquire one. Grant/ending events are actual persisted events, not inferred from a scheduled ending date.

## Verification

Initial HTTP test exposed the missing route (404). Final HTTP test verifies selected history, pagination, a foreign tenant, record-only and audit-only access denial, a unit-scoped audit denial, irrelevant event exclusion, and actual assignment ending (29 assertions). Whole SQLite: 1,053 passing, 24,597 assertions, 140 skipped. PostgreSQL targeted history/role/assignment suite: 3 passing, 180 assertions; missing foreign-key indexes 0. PHPStan zero errors, TypeScript/SSR, module isolation zero refs, token gate and translation catalogues passed; staff navigation tests 6/6. Actual synthetic Chromium flow loaded no history request until the History tab was clicked, showed a recorded role change and reason, inspected a real assignment, ended it, and observed the appended history. The read-only member could see the roles page but not the History tab or history API. Inspected desktop and phone screenshots, tightened the narrow role inspector tabs, reran with 284px tab width and no scroll, at 390px phone width and zero page errors.

## Remaining work

The index is additive and not a production data migration. Existing audit-view permissions are still respected; other module resources and staff/client account lifecycle remain separate ongoing Access work. No real account, production database or live deployment changed.
