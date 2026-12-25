# C4b.3b · Independent access restrictions and one-use reservation

## What I did

- Added append-only, tenant-composite, access-manager-authorized local hold/release/revoke events with exact expected revision. Multiple holds are independent; release names one active case; revoke is terminal. Protected case reason is not copied to audit. Existing C5 financial restrictions remain separately authoritative.
- Grant replay now rechecks current local history and fails closed for missing/invalid/held/revoked history; no new generation or adjustment is issued.
- Added null-default exact server-validated generation payload authority and one immutable initial reservation per grant. Current verified buyer/line, exact current settlement, approved window and capability, current independent restrictions, exact UUIDv4 request/payload and validated digest are required. Exact replay returns same reservation; different request or payload denied. No worker, output, download, retries, capture or financial adjustment.

## Checks

| Check            | Command / observed result                                                                                                                                                               |
| ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Test-first       | Local restriction service and reservation service missing on first focused test (expected).                                                                                             |
| SQLite           | Focused actual synthetic accepted digital order/grant/restriction/generation tests: 8 passed, 79 assertions.                                                                            |
| PostgreSQL 17.12 | Isolated UTF8 elcomware_freshcheck, same tests: 8 passed, 79 assertions.                                                                                                                |
| Scoped PHPStan   | Changed commerce service and neutral contract paths: passed, 0 errors.                                                                                                                  |
| Pint             | Touched source, tests, translations passed.                                                                                                                                             |
| Index audit      | Missing foreign-key indexes: 1 on existing main `commerce_guest_challenges.registered_user_id` (other lane; reported, no workaround). All new lifecycle/reservation FK indexes present. |
| Whole CI         | Exact hosted gate required; no workflow/lock changes.                                                                                                                                   |

The actual tests cover two independently released holds, terminal revoke, stale revision/wrong hold/other tenant/actor mismatch, one real accepted synthetic generation offer, explicit test-only full and payload authority, null default denies, exact replay and changed digest/different request denial, hold denial without resetting reservation. No actual provider, generator, output or payment.

## Screenshots

No screen or route changed.

## Self-review against the guide

Permissions and audit are neutral app contracts; explicit actor's active membership and global access.manage plus signed-in witness. The protected reason remains private. Local history is bounded with a final terminal revoke slot, fails closed on invalid history. C5 holds are independent and rechecked by existing authority. A reservation is not a generated output, completed use, retry authorization or proof of payment.

## Data

Two additive Portal migrations, no seeder changes or owner data. Tenant composite exact grant/event identifiers, unique release of each hold, revision and reservation uniqueness; retained histories refuse rollback. Isolated PostgreSQL and SQLite synthetic tests only. Missing prerequisite table means unavailable and must be reviewed during explicit module provisioning.

## Speed

Bounded per-grant history, indexed organization/grant/revision, exact hold and one reservation lookup. Organization/grant serialized with same-authority transaction. No new page, cache, network or job. Reserve does not fetch actual file bytes or execute payload.

## Questions and gaps

Actual Finance full settlement source, explicit v2 approved window policy, actual registered validated generator payload and generator output witness remain activation prerequisites. Terminal/uncertain worker outcomes require separate durable evidence-backed transition design and no ordinary automatic retry. No live operation, delivery or activation. Existing unrelated guest-challenge index must be fixed by owning lane; hosted integration gate required.
