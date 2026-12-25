# L9f2 — Project and invoice documents with the existing client authority

## Scope

Add actual project deliverable and issued-invoice metadata to the common document source contract, without duplicating project permission rules or exposing staff content. The client-visible document register is not yet enabled.

## Implementation

- Extract the existing account/active-grant/project eligibility batching from the client landing into the same `PortalGrantEligibility` authority. Both the established landing and the new document scope use it. Fresh scope contains exact organization, project, current account and internal destination, constructed from actual current verified client grants, never from request parameters.
- Delivery queries only published versions for currently shared projects in that authorized scope; private versions and internal comments are absent. Native artifacts link to their existing access-checked route; linked deliverables use project files without publishing an unchecked asset URL.
- Finance queries only issued/paid/partial/overdue invoices for the exact permitted organization/project/account, not unrelated or draft invoices. It exposes issued metadata, not guessed totals or a verified receipt assertion. Existing invoice view and current authorization remain authoritative.
- Each source uses one bounded metadata query after the already verified scope, with fixed date/id cursor and literal search. No full documents or per-project comment/line/amount queries are loaded for this register.

## Verification

Red integration: missing fresh document scope. Actual SQLite integration passed 3 tests/326 assertions: shared native version and only issued project invoice, no founder/staff implicit client grant, no delivery when sharing closed, old/new clients denied on imported conflicting account-transfer history, and two source queries after scope. Fresh PostgreSQL including the existing Portal tests: 57 passed, 3,114 assertions, zero missing FK indexes. Full SQLite: 1,028 passed, 23,617 assertions, 138 skipped. PHPStan, Pint, Vite+ and module isolation passed.

## Remaining

Add genuine purchase-document coverage and common cursor aggregation/preview UI. No claim of receipt availability without exact current Finance authority or fresh preview check. No live deployment or real data mutation.
