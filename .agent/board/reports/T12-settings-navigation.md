# T12 · Settings navigation without duplicates

## What I did

Moved the three existing organisation settings destinations into Settings & tools in the main shell: Organisation settings, Team access and Permissions. Removed the repeated inner tabs and profile link (personal Profile is already in the account menu). The original default and `?tab=organisation` alias select the same main entry; existing access and permission URLs remain valid. The old contact draft stayed mounted when switching tabs. Preserve that behaviour for the new sidebar and workspace search only when moving within the same exact organisation/access path; never carry unsaved contact information into another organisation. The existing edit, invite and permission rules are unchanged.

English/French sidebar labels and section/document titles are localised, and the translation audit now covers the changed Access files. The older individual form/table strings remain a later localisation slice.

## Checks

Actual Chromium red before implementation: Team access canonical link count 0, expected 1. After changes the full actual menu and navigation test passed.

| Check            | Result                                          |
| ---------------- | ----------------------------------------------- |
| Pest parallel    | 268 passed; 3,410 assertions; 1 skipped         |
| TypeScript       | Exit 0                                          |
| npm check        | 532 formatted, 367 linted, zero warnings/errors |
| PHPStan          | 0 errors                                        |
| Pint             | Passed                                          |
| Module isolation | 0 refs                                          |
| Token audit      | TOTAL {} dry run                                |
| Client and SSR   | Production builds completed                     |

## Screenshots and browser

Disposable seeded PostgreSQL. At 1440 English, all three Settings peers reached in two clicks; at 390 French, all three in three taps. Direct old alias has the exact default active link. Independent review found that the valid legacy `?view=settings&tab=access|permissions` combination highlighted the default: actual red confirmed it. The shell now matches AccessIndex (only legacy units overrides Settings tabs), and a fresh full browser rerun passed both alias combinations and all previous checks. Contact draft text remained when visiting Team access and returning, and when selecting Permissions through workspace search and returning. Actual organisation switch to a synthetic volunteer organisation discarded the old unsaved draft; the contact inputs were read-only. Switched back and verified the saved name unchanged. In the volunteer's own session no invitation form, role editing select or enabled permission checkboxes existed. No repeated inner nav and no page overflow at both widths. No contact, role or invitation saved. Private screenshots: settings-0/1/2-1440-en.png, settings-0/1/2-390-fr.png and settings-main-nav-mobile-fr.png. Inspected desktop Team access and the phone menu.

Two initial verification-harness issues were corrected: a page-heading selector was ambiguous between shell H1 and content H2; the fieldset itself was not a suitable disabled-state locator. The complete final run verified the actual disabled input and read-only explanatory text.

## Self-review

Uses existing main shell and keeps contextual controls in the section. Same-path preservation is explicit only on Settings peers, not enabled across workspaces or organisations. Does not change backend capabilities or data. The old Settings body still uses legacy internal panels and controls in places; this change only removes navigation duplication and localises headings.

## Data

No new migration or real contact, member or permission changes. Used fictional seeded records and an unsaved marker.

## Speed

No new requests, cache, database query or index. The three links still use the same existing Access endpoint and Inertia page.

## Questions and gaps

Ecosystem's System map and Client journey are contextual views of the Home guide (outside the requested Direction–Settings peer-navigation rule). Kept them as local views. Remaining screen-body translation, workflow and measured performance work continues; no complete production readiness claim.
