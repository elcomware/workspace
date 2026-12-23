# L08 · Immutable archive and migration inventory checks

## Scope

Read-only commit, archive checksum, recorded architecture and review-asset inventory checker, plus migration comparison that lists additions, flags previously tracked changes and deliberately does not certify schema rollback.

## Verification

- Python 4/4 fixture tests: explicit x86-only mode, ARM mismatch refusal, valid checksum but missing reviewed asset refused, initial migration inventory, and changed existing migration flagged.
- Actual clean source intermediate revision `2f03e5aadd5b58eabaf5aba92363314abc57097d` built using locked dependencies from the dedicated local offline cache. The exact x86_64 archive was 100,573,909 bytes, SHA256 `447649da93af30648f6944c2177efe244b8a765adead644fe4b5f76e76accfdb`. The checker verified all eight assets and review fingerprint; explicitly not an ARM artifact. First-release inventory at this revision contains 159 tracked migrations, compatibility unknown.
- Extracted this archive into isolated PostgreSQL 17.12, no demo seeder; both reviewed import previews succeeded with zero draft/media/publication writes, and 60/60 fixed anonymous public paths had initial rendered main content, correct canonical and 200 response; published feed empty. Separate source rehearsal evidence records the details.
- Hosted source CI [51405171217](https://github.com/elcomware/workspace/actions/runs/51405171217) successful at `f86e9ba999e1606840ba0bd67b990943664a1922`.

## Remaining

The real release needs the approved exact final commit, matching native ARM64 runtime/image and PostgreSQL 18 host proof, actual private staging, backup/restore and explicit owner approval. This local x86 archive is rehearsal evidence, not the deliverable for the target ARM host.
