## What I did

Rehearsed the extracted x86_64 archive from exact main 2f03e5aadd5b58eabaf5aba92363314abc57097d. See deploy/production/X86-REHEARSAL.md for the checksum, tool versions and measured results. Added the bilingual owner review checklist and repeatable local-only smoke scripts.

## Checks

| Check                    | Command                                | Observed result                                                                                                   |
| ------------------------ | -------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| Exact artifact source CI | GitHub Actions 51405524110             | success                                                                                                           |
| This PR source CI        | GitHub Actions 51406600010             | success                                                                                                           |
| Archive                  | build-release, check-release-candidate | 100,573,909 bytes; SHA256 447649da93af30648f6944c2177efe244b8a765adead644fe4b5f76e76accfdb; eight assets verified |
| No-demo rehearsal        | smoke-launch-archive.php               | four bilingual drafts ready, eight originals verified, no records imported                                        |
| Public review            | scan-launch-public-review.mjs          | 60/60 HTTP 200, SSR main HTML and canonical match                                                                 |

No new application source, CSS or migrations in this slice. Full checks are recorded by the linked workflow, not asserted individually from this rehearsal.

## Screenshots

No changed interface. Actual extracted application server-rendered all 60 review routes.

## Self-review against the guide

No UI or runtime changes. Owner review list explicitly leaves all decisions pending.

## Data

Fresh isolated PostgreSQL 17.12 only. No demo seeding, production writes, or changes to the owner's database.

## Speed

No new cache, queries or indexes. This smoke is not a performance benchmark.

## Questions and gaps

Actual ARM64 release, PostgreSQL 18, isolated private staging ingress, SMTP, recovery rehearsal and owner public content/image approval remain open. Previous static fallback remains unchanged.
