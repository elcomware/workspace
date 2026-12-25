# C4b · Guest mailbox proof foundation

## What I did

Internal, disabled-by-default guest email verification only (`WORKSPACE_COMMERCE_GUEST_VERIFICATION` name; no environment values changed). An exact server-side review UUID, current C0b prepared digital seller/offer/currency and v1 fingerprint, valid normalized destination and trusted ingress IP are prerequisites. Existing and unknown addresses take the same void/no-data request path; no User lookup, account/contact/User creation, authentication, staff/project grants, purchase acceptance/order, payment or download. Signed-in users use normal existing authentication and #419, not the guest challenge. No public route or registration form in this slice.

A 30-minute random 256-bit mail token is stored as SHA256 only; current keyed/versioned email fingerprint and encrypted temporary delivery destination are retained privately. Resend supersedes the pending same review and clears its old encrypted destination; a live verified session is not replaced. Requests limited by seller+IP (20/hour) and keyed normalized recipient (4/hour); proof attempts by seller+IP (30/15 min) and exact challenge/IP (10/15 min). Future route must use trusted ingress IP, server session review UUID, CSRF and outer abuse controls, generic response and redacted failures. Actual Laravel on-demand notification is queued/encrypted/after-commit with current token/source/destination/key/expiry check immediately before delivery. The current internal mail message is EN/FR one-time code, no unimplemented link or bearer URL. No actual email sent; tests use Notification fake exclusively.

Explicit verification consumes only the exact mail proof once, creates independent 15-minute random session secret stored hashed and returned only in a private server-session DTO (empty JSON/debug). No account or login authority; no existing User status lookup even at proof step. Current proof rechecks seller/review, exact session hash, expiry, current commercial source and current private email fingerprint. Disabled, stale, foreign, expired, malformed, superseded, replayed, rotated-key, corrupted encrypted source and throttled requests deny. Fresh prepared-source checks occur before short seller/challenge lock; any later actual account/purchase command must independently recheck current source and exact session witness. No raw address/token/session in audit or model serialization. Populated rollback refused; superseded destinations cleared, expired/verified transient destination retention/purge required in a later approved lifecycle before live activation.

## Checks

| Check                                                     | Result                                                                                                                                                                                                     |
| --------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Test-first                                                | Four expected missing service errors before implementation.                                                                                                                                                |
| SQLite actual prepared release/policy + fake notification | `vendor/bin/pest tests/Feature/Workspace/Portal/CommerceGuestChallengeTest.php --compact`: 7 passed, 81 assertions; exact #430 candidate d09caa76 with existing buyer consent: 12 passed, 148 assertions.  |
| Actual local PostgreSQL 17.12                             | On exact #430 candidate d09caa76, guest + existing consent + actual canonical Sales digital acceptance + normalized uniqueness: 19 passed, 245 assertions, isolated loopback scratch DB and synthetic key. |
| Scoped PHPStan                                            | 0 errors across changed PHP model/service/notification/migration/tests.                                                                                                                                    |
| Pint                                                      | All touched PHP files formatted.                                                                                                                                                                           |
| Whole hosted CI                                           | Pending final exact integrated source.                                                                                                                                                                     |

Tests prove disabled and authenticated users receive no challenge, initial existing and unknown email paths use fake mail without any User lookups/account writes, destination encrypted and model hidden, notification encrypted/after-commit, secret hashes, exact one-use proof and bounded private session, wrong seller/review/secret, expiry, source hidden, key rotation, unreadable ciphertext, supersession clears old destination, normalized recipient/request and proof throttles, no User/CRM/order/project permission/authentication, immutable history and populated rollback guard. No real emails, credentials, owner data or provider requests.

## Screenshots

None. Internal proof only. Future public C4c route/UI with clean session, CSRF, accessible EN/FR email code verification and ordinary sign-in remains separate; do not present a nonfunctional signup or checkout.

## Self-review against the guide

Invite-only staff admission unchanged. No bypass of normal password/passkey/2FA for existing users; challenge is mailbox proof only. New customer credential creation is separately approved after normalized uniqueness migration and explicit account consent, current proof and exact new User uniqueness; never blind-match CRM/email or mutate existing account. No generic registration, no initial User lookup. Private proof/recipient hidden. Queue delivery revalidates source; actual route must preserve safe server-only context and avoid returning any internal DTO.

## Data

One additive tenant-scoped guest challenge history table with opaque review/challenge identities, hash-only tokens/session, encrypted transient destination and current keyed witness. No User/email account record created or modified. Retained challenge history prevents destructive rollback. Superseded encrypted destination removed; retention expiry cleanup and credential-session redemption still required before production activation. No owner DB or actual email.

## Speed

Exact indexed challenge/review lookup; keyed atomic cache counters limit mail and proof requests, seller/challenge transaction prevents concurrent replay/supersession. No User query on request and no order mutation. Current source before lock and queued recheck; no network provider or full-byte reads under lock. No N+1.

## Questions and gaps

No public verification route, actual signup, login, consent/order/payment or downloadable access. Future C4c controller must authorize public configured seller, hold server review UUID, generic response, trusted-IP throttling/abuse protection, explicit CSRF POST (GET does not verify), no secret-bearing URL/log/old input, secure session rotation and no open redirect. Genuine existing User must sign in through ordinary login including 2FA/passkey; never verified or logged in by mailbox challenge. New customer only after verified session and explicit account consent with normalized uniqueness #429 and actual secure credential validation; atomically one new User/session consumption, no staff or generic project grants. Separate expired transient encrypted address purge/privacy review before enabling actual email. Exact C1b canonical accepted order and Finance/C5/C6/C4 grant authority remain independent. No real SMTP/production activation/deployment.
