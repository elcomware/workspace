# Resource-scoped Access Control Implementation Plan

**Goal:** A single resource permission model for every staff and client surface, with roles, scoped assignments and accountable individual exceptions, enforcing the same decision in server routes, queries, policies and UI.
**Architecture:** The Access module owns a canonical catalog, resolver and effective authorization projection. Existing ownership, tenancy, financial separation of duties, privacy and client entitlements remain mandatory independent constraints. Migrate compatibility by route family without temporarily widening access.
**Tech stack:** Laravel policies/gates, PostgreSQL tenant-scoped constraints, Inertia/React, existing EN/FR catalogues and chiseled UI components.

## Audit baseline (25 Dec)

- Static inventory: 608 route declaration calls across 20 modules. Actual Laravel route table on final local LMS tree: 680 routes, 674 named, 507 organization-scoped work routes, 61 portal-prefix routes. This is not endpoint authorization proof. The JSON inventory is synthetic local route metadata; no application request or user record accessed.
- Existing AccessContext supports tenant memberships, role permissions, time-limited and unit-scoped assignments. AccessControl interface is already cross-module. Existing access.manage fallback is global; 75 PHP files mention access.manage; raw UI booleans and permission-code checks coexist.
- Existing client/learner access is purpose-specific; do not replace row-level authorization with a generic staff grant.
- No production changes or credentials. No route-level test coverage claim from static counts.

## Standards

- Canonical stable identifiers: module.resource.action, e.g. sales.contacts.view / create / update / delete; registered resource actions such as approve, release, export, publish, assign are explicit. Scope-shaped manage and * only cover defined actions in the same resource family; neither grants other modules, tenant access, client entitlements, nor independent approval. Unknown, malformed and unregistered requirements fail closed. Don't infer action meaning from HTTP method alone.
- A membership may have several roles per unit/team, with time-bounded grants and auditable direct positive permission grants. Department membership is not itself authority. Scope is explicit, no expansion by default, no inferred parent-child inheritance until reviewed. Individual grants can be revoked without changing a role. No implicit deny semantics unless approved separately.
- Staff owner/admin authority and migration compatibility must be explicit and tenant-local, not a silent access.manage bypass. Preserve genuine existing authority for reviewed role mappings; no broad expansion, no loss of owner recovery, no suspending or self-granting authority outside policy.
- Permission check and resource scope/ownership both required. Client portal follows own account, project access, purchased product, permitted learning entitlement and actual evidence separately from staff permissions. No leaking unauthorized counts, names, badges or action links.
- Permission lists, action visibility, routes, response data, query predicates, downloads, exports, JSON actions, async work and realtime subscriptions need consistent decisions. UI visibility never substitutes server checks.
- Effective snapshot computed once/request for navigation; no stale authorization across grants/revocations. Durable writes retain locked positive permission witness; revocation and assignment expiry tested. Query count should be bounded; no repeated per-row authorization lookups.

## Delivery gates

A0: Read AGENTS.md and .agent rules at actual latest main. Build an auditable inventory of named route, module/resource, operation, audience, scope gate and data projection. Classify public, account-self, staff, client-entitlement, signed/provider/system separately. Identify legacy use and exceptions. Add automated inventory coverage check (unknown route must fail test, not infer policy).
A1: Introduce canonical permission definition/catalog, resolver and exact-match / scoped manage / scoped wildcard semantics tests. Central authorized snapshot and consistent current transactional witness. No behavior change to old resources until each legacy mapping is explicitly reviewed. Unknown permissions denied; exact view does not create/update/delete/publish/approve; resource manage does not cross module. Test expiry, cross-tenant, scoped assignments, owner recovery, performance.
A2: Add tenant-scoped individual grant records with membership/permission/unit/team constraints, grant/revoke dates, granter and reason, audit history, indexes, idempotency and authority limits. Role editing and assignment must share deterministic grant authority. Add membership and role desk UI with inherited effective permission vs extra direct grant, explicit scope, active/expired status, no blind self grant, EN/FR. Test direct addition/revocation, independent user, tenant, team departure and active dates. Preserve all existing assignments.
A3: Migrate route families in small PRs with explicit catalog/route mapping and actual policy/query checks. Start Access + directory then Sales, Catalogue, Marketing/Publishing/Media, Delivery/Support/Documents, Learning/Performance/People, Strategy/Operations/Reporting, Finance/Payroll/Integrations. For each family, verify list/detail/create/update/delete and domain actions, partial grants, direct URL, export/download, counts/response fields and underlying row scope. No mechanical replacement of role-level finance/privacy/approval constraints.
A4: Replace staff sidebar conditional flags with server-resolved capability projection, route-aware filtering of children and parent groups, shared action affordances. Client shell uses actual account/entitlement capabilities; staff roles never implicitly expose learner/client data. Ensure no empty headers, duplicate menus, stale count or unauthorized links. Test synthetic read-only, assigned lead, finance, CMS, learner, buyer and client-project user in EN/FR / dark/light / phone/desktop. Revocation must remove both UI and actual access.
A5: Finish migration: remove global fallback only after explicit role mapping and production snapshot upgrade test with all existing legacy authority reviewed. Audit zero unclassified named domain routes, zero raw legacy bypass use outside shim, no orphaned permissions, no cross-tenant or unauthorized data. Verify PG migrations, old→new compatibility, complete authorised/denied test matrix, SQLite suite, PHPStan, TS, UI screenshots, query-count bounds. Green per small PR, exact main CI, synced preview preserving 30-path overlay; no deployment.

## Review focus

1. Two independent scopes; identical record IDs in different tenants; user must never see other scope.
2. View-only user sees only permitted views even via direct URL; denied mutation leaves data unchanged.
3. Expiring role and revoked direct grant invalidate request/server data and navigation; concurrent sensitive writes retain valid witness.
4. Finance approval, confidential results, credentials, private files require their original domain/owner checks even with manage.
5. Upgrade of live tenant roles must neither widen existing access nor accidentally revoke actual owner administration. Report exact unmapped cases, do not guess.

## Owner-approved visual acceptance (26 Dec 00:32 UTC)

Use the private 16-screen Access mockup set as the approved reference; preserve composition, density, section order, icons, colors and flows while adapting chiseled elements, connected shared tabs, standard dialogs and controls. Never use the raster itself as app UI, queue a fake notification, invent a status, display unverified contact information, or render another user's confidential data. Use real record counts/actual statuses only. Every menu link is capability-gated, and each route/data query is independently authorized.

| Reference | Surface                 | Acceptance                                                                                                                                                      |
| --------- | ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 01        | Access overview         | Small left summary strip, right attention/quick actions top-aligned; overlapping client entitlements use independent bars; staff-only role table.               |
| 02        | Team accounts           | Filtered paginated staff register, right selected-account inspector; status, role, unit and account security accurately sourced.                                |
| 03        | Team account detail     | Connected Account / Roles & scope / Individual permissions / Security / History tabs; distinct staff team membership and assignment scope.                      |
| 04        | Roles & permissions     | Searchable role list, resource action matrix, selectable inspector explaining actual actions and scope; no default sensitive or wildcard grants.                |
| 05        | Individual grants       | Scoped direct-grant register, dates/reasons, inherited vs direct access and reversible revocation.                                                              |
| 06        | Client accounts         | Separate client register; independent project, product and learning access and acquisition route; no staff role management.                                     |
| 07        | Client account detail   | Real project/product/course entitlement controls, account/security/history, no exposure of learner grades or retained confidential data.                        |
| 08        | Invitations             | Attached team/client tabs, separate scope/policy and expiration/revoke/cancel handling.                                                                         |
| 09        | Audit & review          | Actual scoped review queue, log and expiry views; authorized independent decision and evidence.                                                                 |
| 10        | Invite team member      | Identity → Scope & role → Review; no administrator-chosen password; optional multiple scoped assignments, recipient claims verified identity.                   |
| 11        | Invite client           | Identity → Access → Review. Project contact invitation separate from verified self-service checkout/course claim.                                               |
| 12        | Suspend team membership | Scope preview, mandatory reason and retained role/history; unrelated client and other organization access unchanged.                                            |
| 13        | Add direct permission   | Resource and concrete action picker, scoped dates and reason, before/after effective grant summary.                                                             |
| 14        | Create role             | Details → Permissions, reusable role, no automatic broad privileges.                                                                                            |
| 15        | Staff security          | Distinct authorized password reset, session revocation and membership suspension; never expose secret or recovery code; account-wide control separately scoped. |
| 16        | Client claim            | Verified identity → Review actual granted access → Open unified portal, Elcomware-only customer-facing name.                                                    |

For each real surface record actual route, permissions for approved/denied real synthetic persona, exact browser screenshot EN/FR, desktop/phone and dark/light where applicable, visual differences justified, and actual data/flow verification. Preserve the main sidebar shell and dedicated Access group separate from Settings. No deployment.
