# M2 · Annual review workbench and bilingual workflow

## Scope

Performance workspace: compact left summary and right process guide, shared controls, help tips, translated generated copy and backend validation/feedback, locale-format dates, ratings and percent values. Preserve the user's authored objective, rating label, evidence and decision content and the canonical state machine.

## Implementation

- Shared accessible Combobox for all existing annual review selections, shared DateField and Button; localized default search, placeholder and empty-state text. No new dependencies.
- Responsive list/setup, visible six-step process and compact 2×2 summary; explicit phone metadata. Preserve exact linked strategic target in generated objective criteria. Evidence picker resets to the first objective on success and on review change.
- Keep the document handoff's existing Markdown text, but render outcome preview as real semantic headings and paragraphs rather than a flattened line with raw Markdown marks.
- Server-side changes only translate validation and status messages; state, authorization and calculations remain unchanged.

## Verification

- Initial French browser regression failed on the English annual reviews heading before implementation.
- Actual Chromium on a seeded, isolated PostgreSQL test database, production client and SSR: 12 English/French × 1440/1180/390 × light/dark combinations; 24 list/setup screenshots inspected. Setup has four shared selection controls and a date control, no native selects, and no horizontal overflow.
- Actual separate English desktop workflow: open review with two personal objectives, select second objective and attach evidence, verify reset to first objective, submit all three reviews at level 3, moderate and release with zero bonus and leave, record acknowledgement. All six phases reached; no external calls or email. Screenshots confirm real outcome; first review revealed flattened Markdown, corrected with heading/paragraph structure and a repeat workflow verified two semantic headings and no raw Markdown markers.
- Browser regression is read-only by default, requires explicit opt-in and testing configuration/database/loopback address for synthetic mutations. Use only with the dedicated seeded fixture. No production records.
- Exact candidate hosted checks and independent review required before merge.

## Remaining

French authored labels are intentional, not untranslated UI. Full separate staff-role login journeys, revision, mobile completion, document handoff/export and other People workspaces remain release acceptance work. Do not certify all M2 or T15 from this slice.
