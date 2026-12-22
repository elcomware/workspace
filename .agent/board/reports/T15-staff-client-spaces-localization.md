# T15 · Staff Client spaces in French

## What I did

Localized the existing staff Client spaces header, empty-state and sharing messages, roles, visit
and expiry text, action labels/confirmations, and read-only preview dialog. Counts use complete
singular/plural messages with placeholders and do not derive labels from canonical values. The
page distinguishes sharing switched off, sharing enabled with no granted access, and a client
with no eligible saved-email contact in the existing invitation dialog.

## Checks

- Existing Portal module and application suites: 7 passed / 604 assertions.
- Whole npm check: 736 files formatted / 405 linted with no errors or warnings.
- Whole TypeScript, production build and diff whitespace check passed.
- Exact base `46ff87dcae4ce8c4f74ce1b4524d8b8493d54e21`, staff Blade/Inertia TSX blob
  `4d9b977e928df5c6bde0821a1c582f846e0c1a3f` verified against GitHub.

## Screenshots

Actual Chromium EN1440 and FR390 used a local synthetic data set with real 0/1/2 count conditions,
active reader/approver, expired/revoked and pending grants, and configured/unconfigured sharing.
Authored project, client, contact and decision names stayed exact. The invitation dialog opened
without an eligible contact, role and revoke confirms were dismissed, and staff client preview
opened an inert projection. No Portal mutation, off-origin request, JavaScript error or overflow.
See `portal-en1440.png`, `portal-fr390.png`, `portal-no-contact-fr390.png`,
`portal-preview-fr390.png`, `portal-empty-fr390.png` and `chromium.log`.

## Self-review against the guide

One existing staff TSX and a separate FR catalog delta; existing global translations are reused.
Revoke and role prompts are complete grammatical messages, not pieces glued around a name.
No changes to shell layout, existing invitation controls, state transitions, or Portal context.

## Data

No changes to canonical role IDs, action values, grant ownership, routes, status calculations,
invitation/auth permissions, authored text or preview projection scope. Browser fixtures were
local-only, deliberately blocked Portal non-read traffic, and used an array mailer plus faked
notification delivery. No actual email, resend, mutation or real account was used.

## Speed

Translation and plural selection use existing props and formatting; no extra query, API request,
catalog fetch or dependency.

## Questions and gaps

This is the staff Client spaces UI only. Existing shell/inner heading duplication and English
server flash messages after mutations remain outside the slice; no claim of full Portal or
global localization. The French copy was verified via a temporary catalog overlay; the proposed
keys still need to be unioned in the integration branch.
