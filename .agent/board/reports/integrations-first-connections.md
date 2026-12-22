# External connections · first production-capable adapters (draft)

## Scope

- Real Slack configuration and manager-confirmed fixed test, with encrypted write-only webhook, exact host/path, finite timeout, no redirects or automatic retries, unique durable receipt bound to generation; explicit disconnect invalidates future claims, cannot recall already sent or in-flight messages. 200 `ok` is delivery; uncertain transport is unknown.
- Real Google OAuth connection lifecycle: configured deploy client, same-origin HTTPS callback, short one-use actor/org/session-bound state and PKCE, precise scopes and provider-verified account identity, encrypted grant, local-only detach. Reconnect after expiry (no refresh or file transport yet). No actual account linked in dev. Google will require deployment app credentials and callback log redaction. Scope grants and identity are fake-tested only.
- Native provider desk: Slack and Google functional setup states, HubSpot/WhatsApp/GitHub/AI/Asana Planned; collapsed local previews distinctly not live. Remove credential references from all props and protect detailed legacy logs to authorized managers.

## Evidence

Initial verified red route tests 405 and privacy assertion missing; corrected backend scoped SQLite 14 tests/216 assertions, Google independently 4/61 on PostgreSQL and SQLite, FK audit zero, scoped PHPStan 0, complete TS and SSR build green. Final regression variants and browser proof pending, including generation replay, full-drive grant rejection and scope, ordinary member. Independent reviewers identified and root corrected Slack prior UUID + replacement generation, Google cross-tenant cleanup, Google scope allowlist and callback selection. No real provider requests in any tests. Full hosted CI and exact-head reviews required, confirm production configuration separately.

## Not delivered

Google file actions, refresh, actual Slack delivery to an owner account, automatic notifications, HubSpot OAuth/company lookup, WhatsApp, GitHub, AI. No real credentials or users connected.

### Final local checks and visual polish

Scoped SQLite final 15 tests/229 assertions, PHPStan zero. Actual Chromium EN1440, FR390 light and dark: configured synthetic Slack, preview explicit fixed test, fake transport exactly one delivered receipt, local disconnect, Google honest needs setup. No JS errors or mobile horizontal overflow. Reduced provider rail to 245px and rows to compact size, translated native tabs and delivery state. No live accounts or real sends. Hosted initial run stopped only on Markdown formatting (fixed); repeat pending. No CI or lockfile changes.

Final disposable PostgreSQL scoped suite: 15 passed, 229 assertions, no failures (actual PHP/Pest against a fresh isolated database). All provider HTTP fakes prohibit stray requests. Original browser and compact/dark rerun completed successfully, database shows exactly one synthetic delivered test receipt. No customer data.
