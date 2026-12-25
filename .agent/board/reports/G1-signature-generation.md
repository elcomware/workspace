# G1 · Reviewed signature renderer and transient input authority

## What I did

- Actual fixed versioned HTML email signature renderer in Documents, using table markup, fixed inline presentation and escaped bounded fields only. Only validated mailto/tel/HTTPS links; no supplied script, HTML/CSS, external image fetch or logo. The output is editable standalone HTML. Golden synthetic reference bytes pin the exact reviewed version.
- Default-empty reviewed organization/template configuration requires the exact renderer version, its golden reference fingerprint, a review reference and bounded retention. Internal DigitalCapabilities exposes HTML generation only for that explicit configuration. The stable capability label is translated at display without changing its commercial identity. No actual product is published.
- Authenticated verified external buyer with exact accepted v2 generation line, current consumed intent and historical reviewed finite window can internally prepare bounded server-normalized signature input. Inputs encrypted at rest, opaque UUID and keyed digest bind exact tenant/order/line/buyer/template/review/snapshot; no client checksum trusted. A same request cannot replace data or extend expiry. Current lock witness is digest-only, denies changed/decryption failures, expiry and missing current review. At most five preparations per immutable line, no route.
- Controlled sensitive purge every fifteen minutes, bounded 500 records per invocation, retains opaque identity and reservation history. Command `commerce:purge-signature-payloads` also supports explicit operation. Current access is refused at exact expiry regardless of cleanup delay. Key rotation denies old proof, never auto revalidates it.

## Checks

| Check                  | Real output                                                                                                                  |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Test-first             | Missing input renderer and unavailable registry initially failed intended synthetic tests.                                   |
| SQLite                 | 15 passed, 151 assertions on actual merged 9cde1d2 (G1 renderer, payload reservation and existing active entitlement tests). |
| PostgreSQL             | 15 passed, 151 assertions on isolated UTF8 elcomware_freshcheck, missing foreign-key indexes: 0.                             |
| Scoped PHPStan         | Scoped final source: 0 errors.                                                                                               |
| Module isolation       | xmod: 0 refs.                                                                                                                |
| Whole Pint             | Whole passed; final touched PHP passed.                                                                                      |
| Translation catalogues | 6238 keys each, consistent.                                                                                                  |
| Frontend lint          | npm run check: 1363 formatted, 562 lint clean; typecheck exited 0.                                                           |
| Owner data             | Not touched. Only actual synthetic fixtures.                                                                                 |

True test flow: default unavailable, explicitly reviewed _synthetic_ capability, actual approved Catalogue v2 policy/accepted buyer/line, real encrypted validated payload and one-use reservation, explicit test-only synthetic full settlement and C5 zero only after default-deny. Same request returns one reservation; another request, wrong buyer/line, invalid/corrupt payload or removed review denied. Expired sensitive payload physically purged without resetting reservation. URI header delimiters encoded and text escaped. No provider/capture, worker or output delivery.

## Screenshots

Actual pure PHP renderer generated 813-byte synthetic HTML, SHA256 a86df19a46f53a4fe81dbec62c3ef4e9c970632cb8b4e8b218e91cd186725b92. Chromium preview 640px, no overflow, requests, scripts, images or page errors. Synthetic artifact and visual saved in handoff; not an actual customer's signature or delivered product.

## Self-review against the guide

Free browser tools remain private and unchanged. No arbitrary markup, SVG, uploaded image, external CSS, external request or user data in logging/audit. Private fields are deliberately nonserializable; exact encrypted data is decrypted only internally to verify keyed digest in caller transaction. No output-generation worker or route is bound here. The synthetic preview exercises pure renderer only, not a live delivery.

## Data

One additive Documents migration scoped exact canonical line FK and organization/buyer; private encrypted transient input, digest-only retained identity, guard against destructive rollback. No new seeder. Module/schema missing is unavailable. No deployment or owner data.

## Speed

Bounded fields/bytes and pure renderer, no external dependencies. Existing exact organization/order/line locks plus scoped indexed payload lookup; no file/network/render during lock. No new list queries or queue dispatch. Expired/orphaned encrypted inputs purged in batches, schedule operational monitoring remains required before activation.

## Questions and gaps

Approved actual template/product terms, real digital Finance capture/full proof, durable output phase/worker, exact current grant recheck before atomic output commit and authenticated private delivery remain separate. Do not enable any configuration, publish offer, charge or deliver until approved operational testing. No PDF or logo in v1; browser client free tools unchanged. Whole exact hosted CI required.
