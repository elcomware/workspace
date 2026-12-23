# Workspace mobile and desktop roadmap

This is a plan for later delivery, not a change to the current server architecture or a replacement for the existing T01–T15/M0–M6 acceptance work. Preserve production-like staging and current permission boundaries.

## MD1 — Installable online-first experiences

Two distinct installable web app experiences, Team Workspace and Client Portal, using the same HTTPS Laravel/PostgreSQL application. Retain the marketing website separately, including current responsive pages. Staff mobile prioritizes personal tasks, calendar and urgent actions; the client portal prioritizes invitation deep links, scoped project progress, shared deliverables, approvals and support. Full authoring and reporting remain available through desktop web.

Distinct app manifests, name/icon, start/deep links and install guidance; browser fallback without requiring installation. If using a service worker, cache only versioned public assets and a neutral offline status page. Authenticated HTML, Inertia payloads, protected files, tokens and invitations must be network-only. Verify logout/back, tenant and account switches, revoked grants, no private cache offline, EN/FR light/dark, mobile interaction and measured transfer budgets. Test actual supported Android/iOS/Windows/Linux/macOS browsers and devices.

## MD2 — Native mobile and versioned API pilot

Only after evidence of a genuine need (store/managed distribution, camera/device access, secure storage or push), compile a native shell using a reviewed framework such as Capacitor. The current Inertia server-named page bundle is not a standalone native SPA. Define small versioned JSON contracts that reuse server domain services, policies and audit, not a broad arbitrary Inertia props API. Begin with current authorized context, My Work/calendar and narrowly scoped client project summary and messages. Separate app authorization primitives, system-browser authentication with code+PKCE if OAuth is adopted, secure device storage, revocable scoped credentials, verified links, response/retry/conflict compatibility. No broad tenant token or reusing a third-party calendar grant.

Prove actual synthetic device sign-in/invite, denied cross-tenant requests, grant revocation, reinstall/logout, device version compatibility and updates. App-store and signing/operational decisions separate. The client portal may remain PWA if no native demand.

## MD3 — Desktop packaging only if justified

Installable web app first. Evaluate Tauri or Electron only for demonstrated managed rollout, scanning/printing or controlled local workflows. Keep API and business logic centralized. Signed releases/updates, isolated remote content, no broad Node/native bridge, allowlisted navigation and narrow approved integration permissions. System browser for authentication; actual Windows/Linux/macOS platform and architecture tests.

## MD4 — Selective encrypted local SQLite and sync

Offline is a separate security and product gate. Pilot only approved low-sensitivity personal tasks and structured drafts. SQLite is a local mirror/outbox, not the source of truth. Encrypt data with user/organization-scoped keys held by secure OS storage, no cross-account cache, no backups of keys/plaintext, explicit offline expiry and purge. A disconnected lost device cannot be instantly revoked; disclose this limitation.

Use scoped incremental change cursors and deletion tombstones, revision-based optimistic concurrency, idempotent mutation IDs/digest, reauthorization on replay, durable pending/rejected/conflict state and an explicit user resolution flow. No silent last-writer-wins. Do not queue postings/payments, payroll/HR, client or legal approvals, confidential files, or other high-risk actions in this pilot. Verify two competing devices, retry/reorder/rollback, membership revocation, offline sign-out, next-connection purge and no cached secrets.

## MD5 — Central server/on-premises option

Do not install a separate Laravel/PHP/PostgreSQL database per phone or laptop. The shared accounting, privacy, queues, audit, revocation and backups require a canonical server. Institutions needing private deployment may use one centrally administered LAN/VPN instance with approved TLS, backup, update and role controls, using the existing native or container deployment path. Disconnected federation is a new design, not packaging.

## References

- [MDN: installable PWAs](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Guides/Making_PWAs_installable)
- [Capacitor: Getting started](https://capacitorjs.com/docs/getting-started)
- [Laravel Sanctum authentication](https://laravel.com/docs/13.x/sanctum)
- [RFC 8252 native OAuth](https://www.rfc-editor.org/rfc/rfc8252.html)
- [Electron security](https://www.electronjs.org/docs/latest/tutorial/security)

No mobile API, native packaging, offline synchronization, store enrollment, service-worker cache or deployment was activated by this plan.
