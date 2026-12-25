# C5 · Order dispute review

## What I did

Added the actual Finance order dispute register, selected case inspector, independent reviewer workbench and maker dialog. The existing case service remains the authority. Filing a case creates its own hold; dismissing removes only that case's hold; continuing retains it. No refund, payment, post-decision release or new entitlement is offered. Broad list props omit reason and protected review bindings. The designated reviewer receives only the case review facts with a private, expiring server-held review witness. Shared Finance review styles and native confirmation controls are reused by the existing receipt page.

## Checks

| Check                                                           | Real result                                                                   |
| --------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| PostgreSQL dispute workbench, case authority, receipt workbench | 7 tests, 247 assertions passed                                                |
| Production frontend build                                       | Passed (3.84s)                                                                |
| Frontend whole repository `npm run check`                       | 1,310 formatted files, no lint errors in 555 files                            |
| Targeted PHPStan controllers and register service               | No errors                                                                     |
| Whole PHPStan and TypeScript locally                            | Terminated by shared runtime memory pressure (SIGKILL); hosted gates required |
| Module references                                               | 0 refs                                                                        |
| CSS tokens                                                      | TOTAL {} dry run                                                              |
| Translation catalogues                                          | 6,185 keys each, consistent                                                   |
| Hosted exact final tree                                         | Pending                                                                       |

## Screenshots

Actual production-built app used disposable PostgreSQL and synthetic accounts. English/light desktop maker opened two disputes; French/dark 390px independent reviewer dismissed one and continued the other. Active case hold count then remained exactly one. French/dark desktop register and existing receipt review modal rendered with the shared stylesheet. No page errors or measured horizontal overflow. Six screenshots were saved in Library. This does not establish deployment readiness or every device/locale combination.

## Self-review against the guide

Compact decision register, chiseled controls, semantic states, shared native dialog, independent confirmation, real current and observed billing facts kept distinct. The existing receipt review modal was tested after the CSS extraction. Unavailable values remain unavailable rather than zero. No generic refund, paid, release or entitlement controls.

## Data

No migrations, no schema changes, no production or owner records, no real provider calls. The existing immutable case, decision and scoped hold records remain authoritative. Reason category is limited to the protected maker/reviewer workflow; broad props exclude raw reason/binding/identity data.

## Speed

Bounded register and choices use tenant-filtered joins and batched accepted-order labels. Only the selected order resolves current billing and hold authority; no per-row billing calls or new cache. No asynchronous public/provider work.

## Questions and gaps

Continued holds have no separate later release action in this existing authority. Refunds, financial reversals, disputes requiring a follow-up resolution, and entitlement revocation remain distinct future authority work. Hosted CI is still required before integration.
