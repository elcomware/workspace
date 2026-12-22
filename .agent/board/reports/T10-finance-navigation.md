# T10 · Finance in three clicks

## What I did

- Promoted Invoices, Bank and cash, Journals, General ledger, Trial balance and Periods into the staff Finance menu, alongside the overview. The owner’s follow-up promotes Chart of accounts, Fixed assets and Reports too; all ten Finance destinations now live once in the main shell. Active navigation uses the real section query and retains an explicitly selected legal entity when moving between Finance sections.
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
- 05: Destinations and context checked through actual controls. The duplicate inner Finance rail is removed at every width; entity switching moves into the shared header control, while section-specific actions and filters stay in their workspace. No standalone new page, modal or business rule was invented.

## Data

No migrations or seeders changed. Local installation, seed, media checks and synthetic journal writes ran only on disposable PostgreSQL and storage. A fresh named schema and matching storage link eliminated false orphan warnings caused by reusing demo files across scratch installations. No owner or production data was touched.

## Speed

No indexes, request queries, queues or cache changes. The existing Finance query-count tests passed. The next T14 baseline found 57 of 616 foreign-key constraints without a qualifying leading B-tree index in an isolated PostgreSQL schema; that is a catalog count, not a measured latency or an instruction to add all indexes without checking workload.

## Questions and gaps

- This is the navigation and layout slice, not a complete Finance or hosting release.
- Next: complete Finance localization in slices and use measured T14 query, index, cache and queue work before the heavier T04 reports. Accountant-approved values and production-hosting gates remain separate.

## Independent review follow-up (22 Dec)

A separate code review spotted a print-width regression. I reproduced it in the actual authenticated Trial Balance page at A4 portrait with 10 mm margins: the table's right edge was 750 px in a 718 px print viewport, and the PDF cut off the rightmost credit numbers and the closing heading. Scoped its 46 rem minimum width to screens. The final Finance shell removes the inner navigation at all widths; print uses the full report width, visible overflow and existing compact type token and cell padding.

After rebuilding the actual app, Chromium printed the report with its table and rightmost column ending at 704 px in the same 718 px viewport. I visually checked the generated PDF and extracted both pages: all three column groups and both closing grand totals (demo F CFA 26,157,000) are present. The 390 px screen still shows the mobile cards with no horizontal page overflow, and the 1440 px desktop still shows the table. I also created a synthetic second legal entity in the disposable database, opened its Trial Balance, clicked the staff Journals shortcut and confirmed the URL remained `entity=2&section=journals`. No real records were changed. This is a print-layout fix, not a change to the ledger.

Fresh local check results for the print follow-up: Pest 263 passed / 3,113 assertions / 1 skipped; PHPStan no errors; Pint passed; TypeScript exit 0; module isolation 0 refs; npm check 526 formatted and 367 linted, zero warnings or errors; token audit `TOTAL {} dry run`; production client/SSR build completed. The first local test invocation lacked the scratch application key; after setting an ephemeral key, the full run passed. No repository configuration was changed.

## Owner correction: one navigation, contextual workspace controls

The prior version still showed 11 inner menu links in Journals, including duplicates of staff sidebar destinations. The owner clarified on 22 Dec that every sidebar, Direction through Settings, follows one navigation rule: peer destinations belong to the main shell; workspace menus only contain genuinely contextual functions. Finance now shows all ten destinations in the main Finance group; Country rules remains once under Settings & tools. Journals, for example, retains New entry, search, columns, filters, CSV, row actions and its record-detail panel, without a second navigation rail. The legal-entity selector uses the existing shared Combobox in the workspace's header and retains the section. Its name remains visible in print.

Rebuilt and exercised the real app in Chromium against seeded PostgreSQL: all ten distinct Finance links reached in two clicks at 1440 English and three taps at 390 French, with one active main navigation link per destination, no inner rail and no page horizontal overflow. Used the actual language switch and the legal-entity picker on the phone to select a synthetic secondary entity, then used the main Trial balance link; the selected entity remained in the URL. Both A4 pages still print completely. Code checks after the shell change: Pest 263 passed, 3,113 assertions, 1 skipped; TypeScript exit 0; npm check 526 files formatted and 367 linted without errors; module isolation 0 refs; token audit `TOTAL {} dry run`. Client and SSR production builds completed. This round does not change other workspace menus yet.

## Owner correction: compact checkboxes

The owner reported an extra rectangle behind the Trial Balance checkbox. I reproduced the real input at 13 × 38 px, with the legacy Operations text-field shadows and a default blue check. The shared text-field selector applied to native checkboxes and radios, including those on Finance screens. Exclude those inputs from the legacy normal, compact and light styles without increasing selector specificity. Introduce the shared v11 `CheckboxField`, a native checkbox with clickable label, theme accent and visible keyboard focus, and use it for Trial Balance and Chart of accounts. The compact French label is included in the translation audit.

On the rebuilt application, the input is 16 × 16 px, no shadow, and uses the workspace accent. I clicked the label and verified the actual hide-empty query changed, pressed Space on the focused checkbox to restore the filter, toggled the chart's balance filter, and checked the mobile viewport and dark French visual state with the checkbox unobstructed. Full Pest run (263 passed / 3,113 assertions / 1 skipped), TypeScript, Pint, formatting/lint, module isolation and token audit passed; the focused translation audit was rerun after shortening the French label (2 tests / 10 assertions). Production client/SSR bundles rebuilt; final exact hosted checks run on push.

Independent follow-up review found that the French empty-state instruction quoted the previous checkbox label. Aligned the hint with the visible label and added a two-language assertion to prevent drift. The catalog check reproduced the mismatch before and confirmed the corrected string after; the exact hosted test verifies both catalogs.

## Owner correction: actual brand action colours and chiselled controls

Traced the thick brown to the shared light theme `--accent: #775019`, also used by primary action fills. The checked control had a flat native appearance. The approved brand file under `docs/elcomware_brand_assets/brand_profile/` specifies Antique Gold #D4A853, Burnished Bronze #9E7328, and Obsidian Ink #12161F. The shared brand stylesheet now defines action fill, ink, edge and a separate text accent; shared primary buttons and native-control accent use the real gold, with the dark foreground for readability. The text accent on light remains a contrast-safe blend of the approved bronze and ink, not the old unreferenced brown fill. No public website layout or canvas background was changed.

The native accessible checkbox now draws a recessed well unchecked and a chiselled pressed cut with a dark tick checked, still 16 × 16 px. Forced-colours uses native appearance. Actual rendered Chromium verification confirmed RGB (212,168,83) fill, (18,22,31) tick/foreground and (158,115,40) edge; the New entry primary button uses the same approved fill and ink. The unchecked state, label click, keyboard Space, chart toggle, French dark mobile and forced-colours fallback all passed. Gold on the light surface alone would be insufficient contrast; the bronze boundary and dark tick preserve legibility. Visual screenshots of both themes and button are saved privately.

Whole-repository Pest: 264 passed, 3,115 assertions, 1 skipped. Pint passed, TypeScript exit 0, 526 formatted and 367 linted with no warnings/errors, module isolation 0 refs, token audit TOTAL {} dry run. Client/SSR build succeeded. Scope: shared action/control roles, not every legacy custom decoration. The navigation programme continues separately in PR #6.

## Reviewer correction: shared mobile balance panels

Replaced all mobile Trial Balance account and total card wrappers with the existing v11 `Panel` and its title slot. Removed the custom card border, corner, padding, surface and heading rules, retaining only responsive visibility and mini-table layout. The existing debit and credit values remain intact; used the existing numeric cell formatting to keep them together, with the shared compact font token at very narrow widths.

Reproduced the review finding: 24 mobile wrappers were previously plain articles, not shared panels. In the rebuilt authenticated app all 24 are actual shared Panel sections, grand total first, with labelled opening/movements/closing debit and credit. Retook the required 390 light and dark screenshots, visually inspected them, and verified no horizontal page/card overflow at 390 or 320. The widest demo debit/credit amounts remain on one line at 390; at 320 the compact row label can wrap rather than cutting numbers. Desktop and portrait print remain the comparison table: print right edge 704 px in a 718 px viewport, final closing credit F CFA 26,157,000 visible. No calculation, permission or accounting data changed. Full checks on this slice passed (264 Pest tests, 3,115 assertions, 1 skipped; TypeScript, PHPStan, Pint, format/lint, token and module isolation); final CSS-only refinement was rechecked in actual rebuilt browser. Exact hosted checks run on push.

## Integration with the current main branch

Merged current main's independently accepted Direction and People navigation and payroll/employee privacy changes into this branch, preserving Finance's ten routes, selected entity, shared Panel and brand controls, both People role flags, and both sets of English/French translation keys/tests. No force push or overwrite of the other work.

Integrated verification: 266 Pest passed, 3,309 assertions, one skipped; TypeScript, 529 formatted/367 linted with no warnings/errors, PHPStan, Pint, module isolation (0 refs), token audit (TOTAL {} dry run) and client/SSR production builds all passed. Browser receipt on the combined app, seeded isolated PostgreSQL: all ten Finance destinations in two clicks at 1440 English and three taps at 390 French, no repeated rail, switched to the synthetic secondary entity and retained it when moving from Journals to Trial balance. People independently reran all ten owner destinations, nine operations-officer and eight volunteer destinations, correct active menu and no repeated Organisation chart; the same signed-in owner switched to the volunteer organisation and back, and the controls followed the actual role. All tested screens had no page overflow. The initial sequential test harness reused a saved French locale and timed out looking for an English menu; a fresh isolated rerun explicitly selected English and passed. No actual financial or HR records were used.
