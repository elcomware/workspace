# T10 · Finance in three clicks

## What I did

- Promoted Invoices, Bank and cash, Journals, General ledger, Trial balance and Periods into the staff Finance menu, alongside the overview. Chart of accounts, Fixed assets and Reports retain their own links inside Finance. Active navigation uses the real section query and retains an explicitly selected legal entity when moving between Finance sections.
- Reproduced the T03 journal wrap at 1440. Journal numbers and amounts now remain readable on one line in tested rows; descriptions and draft instructions can still wrap.
- Reproduced the squeezed trial-balance columns at 390. Replaced the narrow presentation with labeled opening, movement and closing debit/credit cards, starting with totals. Desktop and print retain the comparison table. Both presentations display the existing server totals and use the same formatting. No accounting calculation or route changed.
- Localized the new staff links, Finance headings, date controls and trial-balance text. Extended the existing English/French key audit.

## Checks

Source: `ff7cfa9342af4fe2b5b001fccb08a8be77408d2a`. [GitHub Actions 50912796879](https://github.com/elcomware/workspace/actions/runs/50912796879). Browser tests used a built app on PHP 8.4 / PostgreSQL 17 with seeded demo data, not the owner's server.

| Check             | Command                                        | Final output                                                                  |
| ----------------- | ---------------------------------------------- | ----------------------------------------------------------------------------- |
| Laravel tests     | `vendor/bin/pest --parallel --processes=2`     | `263 passed, 3113 assertions, 1 skipped`                                      |
| TypeScript        | `npm run types:check`                          | `> tsc --noEmit`; exit 0                                                      |
| PHPStan           | `vendor/bin/phpstan analyse --memory-limit=2G` | `{"tool":"phpstan","result":"passed","errors":0}`                             |
| Pint              | `vendor/bin/pint --test`                       | `{"tool":"pint","result":"passed"}`                                           |
| Format and lint   | `npm run check`                                | All files correctly formatted; zero warnings or lint errors                   |
| Module isolation  | `php scripts/agent/xmod.php`                   | `0 refs`                                                                      |
| Tokens            | `python3 scripts/agent/tokenize.py`            | `TOTAL {} dry run`                                                            |
| Media             | `php artisan media:doctor`                     | `Media storage is healthy.`                                                   |
| Fresh PostgreSQL  | `php artisan migrate --seed --no-interaction`  | All migrations and seeders completed; existing Reporting module has no seeder |
| Repeat migrations | `php artisan migrate --no-interaction`         | `INFO Nothing to migrate.`                                                    |

Reproduced missing shortcuts and the prior mobile trial-balance failure before rebuilding. Starting on the dashboard, all six destinations were reachable in at most two clicks at 1440 in English, and three taps at 390 in French. Each landed on the expected URL and current link; page-level overflow was zero. The entity ID remained in the URL when jumping between Journals and Trial balance. In the desktop journal, 39 visible amounts/references were on one line and inside their cells. The 390px trial balance showed visible total, debit and credit labels instead of the wide desktop table. In the real journal form I selected accounts, saw Post disabled while unbalanced and enabled when balanced, saved a synthetic draft and saw it after reloading. No entry was posted.

## Screenshots

Evidence archive `Workspace-browser-verification.zip`, `Finance/index.html`, shared privately with the owner: overview, Journals, Periods and Trial balance, with 1440/390 and a dark Trial balance. Includes the before/after wrapping and mobile comparison and the unbalanced-entry dialog.

## Self-review against the guide

- 03: Existing workspace, buttons, panels, theme tokens and locale-aware formatter are reused. Small Finance-owned CSS rules for references and amounts and responsive trial-balance cards.
- 04: Localized the changed shell and the trial balance; human-entered descriptions and names are unchanged. Existing journal form, other Finance page bodies and portal page content still have English text in French mode. These are separate localization slices.
- 05: Destinations and context checked through actual controls. On desktop the inner Finance menu remains for secondary destinations and entity switching. No standalone new page, modal or business rule was invented.

## Data

No migrations or seeders changed. Local installation, seed, media checks and synthetic journal writes ran only on disposable PostgreSQL and storage. A fresh named schema and matching storage link eliminated false orphan warnings caused by reusing demo files across scratch installations. No owner or production data was touched.

## Speed

No indexes, request queries, queues or cache changes. The existing Finance query-count tests passed. The next T14 baseline found 57 of 616 foreign-key constraints without a qualifying leading B-tree index in an isolated PostgreSQL schema; that is a catalog count, not a measured latency or an instruction to add all indexes without checking workload.

## Questions and gaps

- This is the navigation and layout slice, not a complete Finance or hosting release.
- Next: complete Finance localization in slices and use measured T14 query, index, cache and queue work before the heavier T04 reports. Accountant-approved values and production-hosting gates remain separate.
