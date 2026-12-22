# Real provider connections — implementation plan

Requested 22 December: a real place in Settings & tools → Integrations for Slack, Google, HubSpot, WhatsApp, GitHub and AI. Connections must be genuinely operable and configurable, not simulated delivery.

## Order and boundaries

1. Privacy and truthful status: remove secret references from page props; scope detailed connection/log views to authorized managers; distinguish local previews from verified remote connection. Existing legacy rows are never implicitly trusted as credentials.
2. Slack: one organization-specific incoming webhook provisioned by its manager. Encrypted write-only credential, exact official HTTPS host/path, no redirects, bounded request, no automatic sends or retries. Configure/rotate/disconnect without network traffic. Explicit preview/confirmation of a fixed harmless test message; unique receipt per attempt and connection generation, durable claim before network; no queue in first slice; recheck actor/tenant and generation before a bounded synchronous test claim; ambiguous remote failure is unknown, not delivered. No automatic business notifications yet.
3. Google: deploy-configured OAuth web application, fixed callback, one-use short-lived browser/session/actor/organization-bound state, PKCE, validated identity and narrow `drive.file`; local disconnect immediately blocks use. Provider-wide revoke is distinct, with explicit impact confirmation. First workflow: explicitly copy one already-clean authorized Media file to connected My Drive, pinned source and operation ID, permissions rechecked, no arbitrary folder/sharing. No real account connection until owner deployment consent.
4. HubSpot: deploy-configured new-platform OAuth app, fixed callback and endpoints, minimally scoped (`oauth`, `crm.objects.companies.read`); verify portal identity, encrypt tokens, handle refresh/revocation with connection generation guard. First workflow: preview a single company by explicit numerical ID, allowlisted name/domain only; no contacts, deals, CRM writes or bulk sync.
5. WhatsApp, GitHub, AI: separate provider-specific workflows; clearly planned until native implementation. Never pretend local events represent deliveries. No production credential values or real customer records in tests.

## UI checklist

Use existing Integrations master-detail desk, v11 Button/Panel/HelpTip, cream/chiselled tokens, concise EN/FR labels and no duplicated nav. Distinguish Not configured / Configured / Connected / Reconnect / Delivery unknown. No secret echoed, persisted in browser history, debug output, toast or audit. Keyboard flow, 1440 desktop, 390 mobile, dark and bilingual. Real provider service through HTTP fakes with stray requests denied; verify config makes no calls, manager-only access, replay/rotation/disconnect and timeout handling, immutable/authoritative receipts. Green whole-repo CI, independent review, exact-head walkthrough before merge.

## Evidence and deployment gates

Official Slack: https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks/ and https://docs.slack.dev/authentication/installing-with-oauth/ . Google: https://developers.google.com/identity/protocols/oauth2/web-server ; https://developers.google.com/workspace/drive/api/guides/api-specific-auth . HubSpot: https://developers.hubspot.com/docs/apps/developer-platform/overview . Real provider app creation/consent, registered callbacks, worker operational checks, secret-handling and real-account smoke test are later staging gates; no third-party data or credentials requested for dev implementation.
