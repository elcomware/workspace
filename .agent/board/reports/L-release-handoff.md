## What I did

Consolidated 10 launch gates, linked the scoped PRs and the owner review list, and corrected the exact HubSpot environment variable name. The handoff distinguishes source, synthetic local evidence, target hosting and owner approval.

## Checks

| Check                                         | Command / observation                                                                                                            | Real result                                                                                                                                                                                                         |
| --------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Source formatting and hygiene                 | npm run check                                                                                                                    | 1055 formatted files; no warnings/lint errors in 477 files                                                                                                                                                          |
| Exact handoff source CI                       | GitHub Actions 51419184203                                                                                                       | success                                                                                                                                                                                                             |
| Current x86 package                           | Existing build-release, clean exact main f66973c7c5e326d875db5306cace426469f37b11, tree 9ac55b55a2c8a7c0c0744155f15e246eb29b8dea | Created without dependency lock changes; 100,591,632 bytes; SHA256 b8e6c2139f155df3d6f7c973869b02b122b08b92a4c566692222c156d10702b7                                                                                 |
| Archive verification                          | check-release-candidate, explicit x86_64; extracted asset check                                                                  | 8 review assets verified; 49 slot candidates verified; no reference docs tree                                                                                                                                       |
| First-release migration inventory             | migration-inventory --first-release                                                                                              | 159 tracked migrations; previous app/database compatibility unknown                                                                                                                                                 |
| Actual extracted archive                      | Native x86 PHP 8.4.29; production-only locked dependencies; disposable PG17.12                                                   | No demo records; 56 private originals verified, separate local synthetic simulation of 49 slot placements/87 copies, media doctor healthy                                                                           |
| Populated HTTP and SSR from extracted archive | Normal GET, loopback with explicit diagnostic environment                                                                        | 49/49 original slot URLs HTTP 200 with exact bytes and SHA256; all 60 populated review pages HTTP 200, initial SSR main and canonical; both language homes exact hero, three links and ten resolved media URLs each |

The exact x86 source's main push CI is [51419571217](https://github.com/elcomware/workspace/actions/runs/51419571217), pending at the time of this rehearsal report. The new archive is an x86 rehearsal, not the ARM deliverable or final staging approval. The final exact main candidate will be selected after source and evidence merges.

## Screenshots

No UI changed. Actual extracted archive server rendering and media requests were verified; hydrated browser screenshots are not claimed.

## Self-review against the guide

Clear separation of local synthetic proof and actual production acceptance. No live publication, no real rights approval, no claim that the original backlog is fully accepted.

## Data

Disposable PostgreSQL and storage, synthetic identity only. No real records, no migrations added, no backup artifacts/secrets in GitHub.

## Speed

No performance changes in this docs slice; no production throughput claim.

## Questions and gaps

Native ARM64 build, target PostgreSQL 18/Redis/SMTP, private staging and backup/restore on actual host, hydrated role-aware review, exact owner content/media approval and switch authorization remain outstanding.
