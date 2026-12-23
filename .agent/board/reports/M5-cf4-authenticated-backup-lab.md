# M5 · Authenticated backup transport and local restore

## What I did

Rehearsed a self-contained encrypted database and storage snapshot before any R2 provider-backed backup. Used the official age 1.4.0 Linux binary from its release, verified download SHA-256 `63d2f666efd5456eff86c956449ecb322f2b6eb6c5a5af4714ebb318650867cd`. The writer receives only a public recipient; a separate private directory held the synthetic restore identity and ciphertext checksum/length receipt. No real keys or provider access.

## Checks

- Fresh disposable PostgreSQL 17 cluster and two synthetic databases. Migrated and seeded only the source with WorkspaceDemoSeeder. No running app ingress or workers; no external email or provider actions. Capture a custom-format PostgreSQL dump plus two synthetic private/public file objects and bounded metadata, internal SHA-256 manifest, fixed-member self-contained tar.
- Encrypted with age authenticated recipient encryption. Wrong private identity, truncated ciphertext and bit-flipped ciphertext all rejected. Failed partial plaintext removed before extraction or database use. Successful decrypted archive byte-identical; fixed member inventory, internal SHA-256 verification and storage tar path/type checks, then restore to fresh database.
- Verified exact canonical row-set digests across **279 PostgreSQL tables** and matching hashes for both files. Ciphertext 1,650,699 bytes; capture/encryption 302ms; restore and all checks 5,168ms. Local disposable workload only; not a representative production RPO/RTO, and the two files were synthetic transport fixtures.
- First GnuPG attempt could not start its agent in this environment; no unsafe fallback or bypass. Standard age replaced the tool.
- Previous exact-native-archive restore report separately verified actual app authorization, restricted database identities, portal asset/ledger export and app-key continuity. This run strengthens authenticated transport; it uses the current local candidate overlay, not an immutable latest release or an independent real host.

## Screenshots

None: terminal, cryptographic rejection and database/file verification.

## Self-review against the guide

No custom cryptography. Recipient encryption does not establish producer identity on its own; independently controlled whole-object receipt is required. Keep production APP_KEY, operator restore identity and credentials outside the backup object and separate from uploader. Never ingest unauthenticated plaintext or automatically replay restored external-send queues.

## Data

No real account contents, migrations outside disposable lab, provider upload or live data. Both lab databases and all synthetic files/identities were cleaned up.

## Speed

Observed tiny synthetic capture/restore metrics only. Size and retention budget must be measured on representative data.

## Questions and gaps

First R2 provider-backed rehearsal is a separate owner-approved disposable private bucket/prefix and unique self-contained encrypted object, short prefix lock, separate read-only restore identity, read-back SHA-256/length, harmless overwrite/delete denial, and actual restored application verification. A control-plane administrator can change lock rules. No blanket object-age expiry on a deduplicated repository; use its own retention/prune or independent snapshots. No app-media adapter switch. Actual isolated host, encrypted offsite recovery/key custody, representative volume and RPO/RTO remain open.

Reference: [age official release](https://github.com/FiloSottile/age/releases/tag/v1.4.0).
