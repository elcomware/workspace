# T15 · Document Studio issue date

## What I did

Compose → Details uses the existing locale-aware DateField for Issue date
instead of showing the browser's native US date presentation. It keeps
Document Studio's existing required date validation, ISO date state and draft
payload. It reuses the existing Issue date and Select a date translation keys.
Only Modules/Documents/resources/js/Pages/documents/index.tsx changed.
Exact base 04ac52d829f90a06725ea2e4415d73bb1a3465e8, original file blob
b2e1c42ec0c50eeb59fa1864fd88a070e702d95d; the scratch copy was detached
before writing.

## Checks

| Check                               | Result                                                                        |
| ----------------------------------- | ----------------------------------------------------------------------------- |
| Vite+ scoped check                  | One file correctly formatted; no warnings or lint errors                      |
| Client and SSR build, TypeScript    | Exit 0                                                                        |
| Actual Chromium EN 1440             | 22 Dec 2026 by default, 23 Jan 2027 after change; saved 2027-01-23            |
| Actual Chromium FR 390              | 22 déc. 2026 by default, 4 févr. 2027 after change; saved 2027-02-04          |
| Independent synthetic database read | Two saved draft versions persisted exact ISO values 2027-01-23 and 2027-02-04 |

The browser checked localized accessible button text, required input,
canonical payload, existing draft-save confirmation, and no page errors or
horizontal overflow. Full repository tests were not run in this isolated slice.

## Screenshots

workspace-resume-evidence/t15-document-issue-date/index.html: synthetic
edited date in desktop English and phone French.

## Self-review against the guide

Uses shared DateField and its locale formatter. No local CSS, authored data,
document layout or save-action logic changed.

## Data

Two drafts in isolated synthetic SQLite only. No live documents, mail,
approval, external communications, or schema changes.

## Speed

No reads, writes, queues or cache behavior changed.

## Questions and gaps

No additional locale catalog keys needed. This changes only Compose issue
date, not other native date inputs.
