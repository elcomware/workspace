# G2 · Durable one-use generation, encrypted result and current access

## What I did

- Added a private neutral current execution witness. Existing immutable reservation remains admission only. Exact one-per-reservation running attempt is claimed under fresh canonical buyer/accepted v2/payment/window/C5/local restriction and capability facts. The server worker does not impersonate a signed-in buyer; exact persisted running execution is the only source for the actual Documents renderer.
- The renderer obtains exact encrypted validated input under a bounded authority transaction, then renders the actual fixed HTML signature outside that transaction. Final commit repeats current grant and exact payload verification; encrypted bounded bytes, SHA/size and completed attempt are atomic. No partial output, no new attempt after completed/uncertain/confirmed-no-output. Expired running fence moves to uncertain (bounded explicit scheduled recovery; never retry).
- Default-off authenticated GenerationDispatch checks current reservation/payload, valid async queue and actual buyer. After-commit scalar-ID ShouldQueue job invokes the internal worker; no synchronous buyer rendering. At-least-once job delivery cannot duplicate the output. The job rechecks the explicit flag; actual generation still requires real full settlement and current grant.
- Neutral authenticated current completed output access checks exact buyer/grant/settlement/window/C5/local scope, completed attempt, expiry and actual decrypted SHA/size; no creation, no raw input dependence after transient input purge. Private HTML bytes are in-process nonserializable only. No route or live delivery; CMS owns buyer UI and protected attachment. Neutral input preparation exposes existing bounded G1 signature schema.

## Checks

| Check           | Real result                                                                                                                                                         |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Test-first      | Actual server worker missing, then actual default-off dispatch missing, expected failures before implementation.                                                    |
| SQLite          | Exact merged main f2b25af with complete G2: 17 passed, 241 assertions.                                                                                              |
| PostgreSQL17.12 | Exact merged main f2b25af with complete G2: 17 passed, 241 assertions; missing foreign-key indexes 0.                                                               |
| Scoped static   | Earlier execution/current output contracts and providers: PHPStan 0 errors, xmod 0 refs. Exact queue/recovery rerun interrupted by cold reset; hosted gate pending. |
| Whole CI        | Pending exact hosted checks.                                                                                                                                        |

Actual success: real canonical signature order, actual G1 registry and encrypted payload, independently explicit synthetic full settlement and C5 proof, one reservation, fake queue after-commit scalar job, manually execute actual server worker with web Auth logged out. Held then released; exact encrypted output once, duplicate receipt, no redispatch. Change C5 after actual deterministic render denies final output commit, terminal confirmed-no-output/no retry. Expired stale attempt marks uncertain via command even while grant held, never reclaims. Wrong buyer, corrupt SHA, post-output local hold and expiry fail closed. Transient input purge does not erase a still-authorized completed output; output expiry purge retains durable metadata. No real payment, buyer or external side effects.

## Screenshots

No UI or public route changed here. Actual G1 synthetic HTML renderer preview remains the output format proof; G2 tests decrypt the exact synthetic generated HTML and verify SHA/bytes, never send it to a user.

## Self-review against the guide

No custom HTML/CSS, logos, script or network. Worker job stores organization and reservation IDs only; no raw input, bytes, email, provider token or credential. Current output is a private in-process value, not reusable token; route must serve attachment, no inline HTML, no-store, fresh authority every time. Stored output is not permission. Same-error/uncertain results remain terminal without ordinary retry; no finance mutation.

## Data

One additive Portal migration for attempt and encrypted outputs. Existing reservation history untouched except supporting exact composite unique index; new attempt/output scoped FK and uniqueness. Retained histories prohibit destructive rollback. Sensitive output cleared at exact approved finite access expiry or buyer deletion via bounded schedule `commerce:purge-generated-outputs`; stale attempts marked uncertain by `commerce:mark-stale-generation-attempts`. Scheduler health/retention monitoring required before activation. No owner data, seeders or deployment.

## Speed

Indexed per-reservation/attempt/output lookup, bounded current grant scope, one current selected output decrypt <=8 KiB, no storage network or external renderer. Pure rendering outside worker validation transaction. Encrypted small bytes and completion in one transaction. Async queue opt-in only, no sync request rendering. No page list authority loop.

## Questions and gaps

Actual digital provider/Finance durable full evidence, reviewed product/template configuration and operational worker/queue verification before any activation. The environment name `WORKSPACE_COMMERCE_GENERATION_DISPATCH` is default false, never changed here; actual active route separate. Output read and actual buyer form/status/attachment need CMS integration and synthetic complete workflow. No live product, provider, deployment or unapproved charge.
