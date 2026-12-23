# L08 · Immutable release evidence

Use the exact clean, green source revision and the reviewed release builder. The archive checksum is necessary but does not prove that the reviewed originals are present, that the build machine matches the target architecture, or that a database rollback is safe.

After creating an immutable candidate on its approved builder, run the read-only checks below with the actual revision, artifact directory and explicitly approved manifest fingerprint.

```sh
python3 deploy/production/bin/check-release-candidate.py <exact-commit> <artifact-directory> --manifest-sha <review-manifest-sha>
python3 deploy/production/bin/migration-inventory.py <exact-commit> --first-release
```

The archive check verifies the known release checksum and recorded Linux ARM64 build architecture by default. It streams the archive without extracting, confirms only the eight exact launch media originals and versioned manifest are present in their required locations and excludes the reference tree. A separate explicit x86_64 mode is for a local rehearsal only. A recorded ARM builder is **not** proof that runtime images or the target host are ARM64; record actual image architecture and runtime tests separately.

For a later release, use the exact prior running application revision via `--previous <previous-release-commit>` instead of first-release. The inventory reports newly added tracked migrations and refuses altered/deleted existing migrations for operator review. It never executes database operations and intentionally leaves schema rollback compatibility unknown. Verify old code against the new schema on an isolated restored copy, including the relevant read/write journeys, before asserting compatibility. For this first Laravel release the prior static site has no prior application database to roll back to; static rollback and application/database recovery are separate.

Record exact commit and full passing CI link, checksum, review manifest SHA, measured image and host architecture, added migrations and actual compatibility result. Run both content and private media verification from the extracted artifact with synthetic fixtures before the authorised first host intake. The approved host, real ARM build, backups and actual release rehearsal remain outstanding.
