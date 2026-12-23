# L03 · Staff and client route families for the production handoff

This is an application route inventory and local functional acceptance, not an activated Cloudflare Access policy. Keep Laravel's own sign-in, invitation, verification and permission boundaries regardless of whether an edge staff policy is enabled.

## Staff-only route families

At exact main `78e2277a`, Laravel's route inventory includes 395 entries in the `/work` family, all with authentication and verification middleware. The back-office path coverage is:

- `/work` and descendants, including the organization workspaces.
- `/dashboard`.
- `/notes` (authenticated, verified personal notebook action).

Configure prospective staff-only edge coverage for those families, not the entire domain. Confirm the actual deployment's exact registered route and ingress policy before launch. Do not assume edge Access establishes organization membership or permission.

## Shared account and client journey

The staff policy must not make the following normal application-managed entry and account flows require a staff Access account:

- Public login and logout, invitation-only onboarding/registration, password reset and recovery.
- Email verification, account security, two-factor/passkey sign-in and personal settings.
- Client invitation acceptance and `/portal` client project, files, reviews and support journeys.

Client grants and application/session permission checks remain required; being outside the staff-only edge policy is not anonymous access. Public and private media/storage delivery has separate application semantics; do not treat an entire media prefix as unrestricted. Provider callbacks and realtime remain separate later integration work unless explicitly configured and reviewed.

## Public marketing

Home and EN/FR approved marketing pages, public contact and careers entry forms, sitemap and published site delivery/feed remain public according to application publication state. Production publication, form delivery and privacy rules must be reviewed independently. Staging is private and not indexed. No customer data, private files or account responses should be publicly cached.

## Local evidence

On isolated application-managed sessions without Cloudflare Access or a provider connection, the existing ordinary sign-in, valid password recovery, staff invitation and client invitation acceptance tests passed: eight tests, 150 assertions. The client acceptance fixture includes an ordinary authorized project visit after invitation and verification. No real notification or external service was contacted. L01 separately verifies all four actual team/client sign-in browser views and a synthetic authenticated dashboard.

The Codex handoff must still rehearse actual staff and client routes on private staging, with normal account, mail-sink and permission behavior, and verify edge configuration and host isolation before any owner-approved switch. No changes to DNS, edge policy or the live apex were made.
