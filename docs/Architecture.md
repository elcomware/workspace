# Production direction

## Decision

Build one Laravel application and deploy it as a modular monolith. Use Laravel’s web sessions, Fortify and policies for identity, Inertia and React for interactive screens, PostgreSQL for authoritative records, Redis for cache and queues, S3-compatible private objects and Reverb for live invalidation. Keep Inertia SSR available for indexed content. The earlier WordPress, Payload and Go alternatives remain in the prototype archive. This starter has no second CMS or separate authentication backend.

## Working examples

The [application map](Application-map.md) describes the three interfaces, module responsibilities and future contracts. The first independent module is [Media](Media-walkthrough.md). Follow the folder workflow to learn module registration, business rules, actions, queries, policies, migrations and React.


An authenticated, email-verified user creates a Tiptap JSON note. The controller validates the shape and byte limit, assigns the owner from the authenticated request, and persists to personal_notes. The dashboard renders plain-text summaries of the six latest notes and groups activity into seven local calendar days. Echo receives an optional private event and fetches fresh data through the authorised route. The broadcast carries no note body. Uploaded avatars go to the configured private disk. Their fetch route derives the owner from the current session.

## Code ownership

| Responsibility | Current location | Expansion rule |
|---|---|---|
| Authentication | app/Actions/Fortify and config/fortify.php | Keep framework flows and test account lifecycle |
| HTTP boundary | routes, app/Http and app/Events | Authorize before reads and writes, return minimal props |
| Data | database/migrations, factories and seeders | Core schema here. Module migrations live under Modules/Name/database/migrations |
| Client | resources/js/pages, components, hooks and layouts | Keep shared typed controls and keyboard support |
| Design | resources/css/app.css and public | Use Elcomware assets and light-first theme |
| Infrastructure | compose.yaml, config and .github/workflows | Keep service secrets external |
| Reference | docs/prototype-v11 | Preserve former workflows as acceptance examples |

## First delivery sequence

The Media example already provides owner-only libraries, browsing and nested folder creation. Complete Access before extending those folders to team members or accepting files.

1. **Access.** Organisation bootstrap, invitation redemption, membership scopes, role permissions, consent, audit and recovery. Demonstrate two isolated organisations and one person with different permissions in each.
2. **Shared media.** Complete the [media foundation](Media.md) before the CMS picker. All domains share the same policies, file versions, usage checks and retention pipeline.
3. **Publishing.** Rebuild the page, menu and locale editors with drafts, review, scheduled publication, rollback, media and accessible previews. Migrate approved public content separately.
4. **Sales.** Capture one website brief, qualify it, create a versioned proposal, accept it and start a project without copying contact details. Prove retries do not duplicate the conversion.
5. **Delivery.** Implement boards, dependencies, cost and quality forecasts, versioned deliverables and client approval. Demonstrate that one client cannot request another client's files by changing IDs.
6. **Documents and people.** Add letterheads, templates, reviewed correspondence, hiring stages, employee conversion, onboarding owners, goal evidence and appraisal sign-off.
7. **Finance and strategy.** Validate the chart of accounts, period controls and local payroll rules with accountable specialists. Connect financial and stakeholder indicators to strategic plans, annual unit plans and offer performance.
8. **Operations.** Add provider adapters, signed webhook validation, delivery retries, recovery drills, deployment monitoring and tested exports. Pilot with fictional records before importing any live data.

Use the archived [workflow walkthrough](prototype-v11/docs/Prototype-Walkthrough.md) as a UX reference. No prior fixture, access token or demo password should be migrated.
