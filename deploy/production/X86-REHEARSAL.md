# Local first-release archive rehearsal | 23 December 2026

**This is an x86_64 rehearsal, not the ARM production deliverable.** No environment was deployed, no live DNS or site changes, no real account, data or mail created.

| Evidence                          | Verified result                                                                                |
| --------------------------------- | ---------------------------------------------------------------------------------------------- |
| Exact source revision             | `2f03e5aadd5b58eabaf5aba92363314abc57097d`                                                     |
| Source tree                       | `c91dd3198a0af3410cf491accc78e68c01c00cbb`                                                     |
| Exact main CI                     | [51405524110](https://github.com/elcomware/workspace/actions/runs/51405524110) successful      |
| Archive SHA256                    | `447649da93af30648f6944c2177efe244b8a765adead644fe4b5f76e76accfdb`                             |
| Archive size                      | 100,573,909 bytes                                                                              |
| Recorded architecture             | Linux x86_64                                                                                   |
| Builder                           | PHP 8.4.29, Composer 2.11.4, Node 24.24.0, npm 11.21.3                                         |
| Local database                    | fresh isolated PostgreSQL 17.12 (target remains PostgreSQL 18)                                 |
| First-release migration inventory | 159 tracked migrations; no previous Laravel production schema, rollback compatibility unproven |
| Review manifest fingerprint       | `2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c`                             |

Built from the clean exact commit using the existing release script and offline locked dependency caches. Composer platform requirements, npm production dependencies, browser/SSR assets, three narrow reference media copies and lock hashes passed. Checked archive integrity and recorded architecture with the new review inventory checker: all eight reviewed asset originals present; no docs tree.

Extracted archive into a fresh disposable local database, no demo seeder. Synthetic verified owner and organisation, explicit English and French site locales and media libraries created by normal application actions in that fixture only. Both review commands in read-only mode succeeded: four bilingual editorial drafts ready, eight media originals verified, zero pages, media or public entries written. Ordinary 60/60 public review routes returned HTTP 200, initial main SSR HTML and correct canonical in the same no-demo archive; public feed empty. The owner-facing page list is `PUBLIC-REVIEW-PAGES.md` and every decision remains pending.

Separately verified the production runtime/effective guard against the integrated application contracts before and after creating a local config cache, using only synthetic disconnected settings. The preflight accepted the configuration but does not attest the host, SMTP, Redis, TLS, PostgreSQL 18 or connector.

## Reproduction boundary

The test-only scripts `scripts/agent/smoke-launch-archive.php` and `scripts/agent/scan-launch-public-review.mjs` remain outside the runtime archive. Use only in a dedicated local testing fixture with outbound delivery disabled. The rehearsal deliberately excluded production data and never applied or published the review import.

Actual final ARM64 image and artifact, target PostgreSQL 18 compatibility, resource measurements, private staging ingress, real backup/restore, owner review and final release authorization remain outstanding. The previous static release is preserved; no prior Laravel schema exists to establish rollback compatibility.
