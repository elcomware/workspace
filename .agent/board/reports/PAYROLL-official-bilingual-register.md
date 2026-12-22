# Payroll · Bilingual register and voucher screens

## What I did

Localised the official Payroll register, voucher editor, finance review, payment-record controls, approval history, help and known status labels. The payroll register uses “Net pay” so French reads “Net à payer”, not the invoice-specific “Hors taxe”. Known statuses display in the selected language without changing the values used for decisions or exported rows. Only the five system-produced breakdown labels carry display markers; a configured component whose name happens to match a system label is left exactly as entered. Employee names, job titles and contract values are unchanged.

Moved the four compact payroll summaries to the left of the existing Prepare payroll panel when this panel is available; no empty panel or duplicate navigation is made for other views. On narrow screens amounts use complete compact rows rather than breaking the FCFA unit. The new draft-estimate desk and existing voucher workflow are unchanged.

## Checks

- The complete People feature folder passed on PostgreSQL 17 and SQLite: 13 tests and 406 assertions on each.
- Whole-repository TypeScript exited 0. Scoped Vite+ formatting/lint, PHP syntax/Pint/PHPStan, CSS token audit and `git diff --check` passed.
- The existing official page was inspected in actual Chromium before and after, on a disposable PostgreSQL database in French dark mode at 1440, 390 and 320 px. The before proof showed English headings and actions and a divided FCFA unit at 320 px. The final after run exited 0. It checked the “Net à payer” column, aligned preparation panel and vertically aligned money tile labels on desktop, intact money amounts and no viewport overflow on phone, French draft and approved views, raw CSV status values, and the distinction between a translated reserved label and an identically named custom label.
- See the exact review branch for hosted CI.

## Screenshots

Actual app captures: `payroll-official-before-fr-dark-{1440,390,320}.png`, `payroll-official-after-fr-dark-{1440,390,320}.png` and `payroll-official-after-{detail,voucher}-fr-dark-320.png`. The scoped replay is recorded in `payroll-official-after-run.log`.

## Self-review against the guide

No new sidebar, larger cards, fictional counts or visible colour bars. The existing action and scope controls are preserved. Branded-document data keeps its original labels; the CSV's existing exporter uses visible translated headings while retaining raw row values. The browser’s native month picker is unchanged.

## Data

No migrations, payroll calculations, rates, contractual changes or payments. Real browser rehearsal used disposable seeded payroll plus a synthetic custom component designed to share a system label; no owner data was read or changed.

## Speed

No new database query in the official Payroll dashboard. The formatting and layout changes apply only to the register and voucher presentation.

## Questions and gaps

This slice changes official Payroll presentation only. It does not complete translation of every other People workspace or change the separate draft-estimate workbench.
