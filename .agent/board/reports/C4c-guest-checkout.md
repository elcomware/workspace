# C4c — Guest purchase review access

## Scope

An optional guest-specific review access flow: email proof request, explicit POST of the emailed one-time code, and creation of a genuinely new customer account only after explicit current reviewed account consent. The exact current seller, offer, currency, publication fingerprint and account consent digest stay in a server-side session. No generic public signup, automatic login, staff/project access, acceptance of a commercial order, payment or fulfilment occurs here. Existing accounts remain unchanged and proceed to ordinary authentication.

The feature is unavailable unless all existing commerce review, guest verification, guest registration gates and both owner-reviewed consent text values are enabled. No invented production consent or actual mail. French offer navigation and price formatting use the correct guest locale; every new label is canonical EN/FR. Guest screens are separate from the protected workspace shell.

## Evidence

- SQLite and PostgreSQL 17 synthetic tests: 20 passed, 407 assertions each (guest route, challenge, existing checkout).
- PostgreSQL `db:index-audit`: missing foreign-key indexes 0. The additive registered-user index corrects the previously identified missing index, without rewriting credential history.
- Scoped PHPStan: zero errors. Frontend typecheck, client build and scoped formatting/lint passed; translations regenerated.
- Real isolated Chromium browser: EN desktop 1440×900 light, FR phone 390×844 dark. Each traversed email, fake notification proof POST, account consent and credential form, then normal login (HTTP 200 registration). No horizontal overflow or page errors.
- Browser findings fixed: guest shell incorrectly inherited workspace UI, missing French labels/locale-formatted price, shared route-rate-limit budget. Added regression for independent action budgets.
- Evidence zip contains six synthetic empty-form screenshots, no email codes or passwords. Hosted whole-repository gate is mandatory before integration.

## Operations

Additional environment setting names only: `WORKSPACE_COMMERCE_GUEST_ACCOUNT_CONSENT_EN`, `WORKSPACE_COMMERCE_GUEST_ACCOUNT_CONSENT_FR`. Neither has a default. Existing consent version and all feature gates remain default absent/false. An operator must supply reviewed, current bilingual account consent and approve mail delivery; these are not enabled by this work. Private response headers prevent caching/indexing; proof and credential POST values are removed from the input bag and never returned in validation flash. A completed route rotates the session and enters ordinary login with an internal intended review, not an authenticated purchase.
