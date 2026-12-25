# C4 · Verified buyer Downloads

## What I did

Added the buyer's own retained file-grant register and selected live access check. The list starts with current verified consumed intent and joins only its exact immutable file grant and batched verified Sales order match. It displays minimal product, order reference, release label/revision, issued and access dates; it does not infer payment, current access or provider success from stored records. No private delivery path, financial evidence, internal order or buyer identity, grant pin or provider data is serialized.

The actual authorized POST attachment route uses the current Portal delivery authority, same-byte Media preparation and fresh final authority recheck before streaming. It returns private/no-store attachment headers, no sniff and no open or signed Media links. GET/range requests do not deliver files; no user-controlled asset id/filename, no generic Media access or grant creation. The route remains explicitly disabled by default (`WORKSPACE_COMMERCE_DOWNLOADS`); production requires shared Redis/database cache and one bounded spool lease across workers, request throttle and short-lived preparation. Audit records only the actual authorized grant event, not a fabricated successful receipt.

ClientShell navigation includes Downloads. Actual visual inspection identified the new page missing from the existing own-shell list; the narrow route entry was corrected so external buyers see only the client shell and never a duplicated staff menu.

## Checks

- Actual SQLite and PostgreSQL 17.12 Downloads/checkout regression: 9 tests / 235 assertions each. Real accepted order, immutable grant, current Portal authority and exact Media bytes; the synthetic Finance full-settlement witness is explicitly injected only in the fixture because production digital settlement is not yet available.
- Tests verify default off, current verification epoch, foreign buyer, audit metadata, selected-only live status, no current access call on unselected metadata list, GET/range denial, shared preparation lease contention and actual restriction imposed before streaming: zero bytes emitted.
- Production frontend build 4.03s; actual EN/FR browser with single client shell, correct attachment bytes, two independent buyers, foreign grant denied, no page errors and no measured horizontal overflow.
- Whole TypeScript check passed with exit 0. Whole npm check passed, 1,368 formatted files and 563 linted, module boundary 0 refs, CSS tokens TOTAL {}, generated canonical dictionaries 6,246 keys each; targeted PHPStan passed with zero errors.
- Full hosted exact gate required; whole PHPStan/Pest not rerun locally. No deployment or real digital financial settlement is claimed.

## Screenshots

Verified actual production-built EN/light desktop 1440, FR/dark mobile 390 and FR/dark desktop 1440 on disposable local PostgreSQL. A test-only Finance witness supplied exact independently verified settlement for synthetic records; actual Portal and Media services delivered the exact synthetic text file. All screenshots with the corrected single client shell are in Library. No live customer data, actual provider payment, email or external file distribution occurred.

## Self-review against the guide

Compact left register and right inspector, shared Panel/Button and ClientShell, chiseled dividers, concise translations. No duplicate staff shell, no unsupported Pay or download action when authority unavailable. Native attachment POST only after explicit click; no client-side whole-file buffering. A restricted grant remains retained metadata but does not display a ready button.

## Data

No schema changes. Current buyer identity proof and immutable grant remain separate from staff/project access. Actual financial settlement and hold checks are owned by their existing authorities. The browser fixture is temporary and not committed.

## Speed

Bounded 25-record intent page with exact indexed grant filter and batched Sales read; no per-list-row current access or storage stream. Only explicit selected row resolves current authority. Deliberate POST rechecks permission around byte preparation and before first response bytes; preparation is limited by Media's configured size, one shared lease and request throttle.

## Questions and gaps

Production delivery remains default off. Before enabling, confirm real digital settlement proof and release rights, shared Redis/database cache, worker/request and streaming deadlines shorter than the 900-second lease, temp disk capacity, reverse-proxy private no-store and operational rate limits. Synthetic Finance tests prove integration behavior, not live payment availability. An already-started delivery cannot reclaim sent bytes; subsequent attempts recheck authority. No provider, credentials, DNS or live deployment touched.
