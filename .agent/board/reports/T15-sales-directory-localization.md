## What I did

Translated Sales pipeline board/list and Contacts directory headings, controls, help and accessibility names. The existing enquiry dialog now uses translated field labels, options, help and feedback. The source performance summary keeps authored channel text unchanged.

## Checks

- Current GitHub main 46ff87dcae4ce8c4f74ce1b4524d8b8493d54e21 verified the isolated source blob before editing.
- Scoped formatter, TypeScript, client and SSR builds passed. The patch applies to the exact original directory source. Both language maps have 80 additive keys, including shared Stage and No date wording already agreed for the dashboard.
- Synthetic PostgreSQL Chromium EN1440 and FR390 passed board/list switching, localized Contacts and both enquiry dialogs, canonical form option values, and the duplicate-check GET before the Contacts dialog. No overflow, JavaScript errors, or Sales writes. Exact Sales browser asset: sales-Cqpee0YU.js.

## Screenshots

Pipeline, Contacts directory and contact-create dialog at English 1440 and French 390.

## Self-review against the guide

Board lane IDs, filter and form values, query links and actions are canonical. Contacts still refreshes duplicate checks before opening the existing creation flow. The genuine empty pipeline introduced in #130 remains intact. The task does not translate authored contacts, organisations, source labels or briefs. Sales stage labels are contextual; shared reporting plurals and the CMS list label remain unchanged.

## Data

No schema, permissions, server routes, business rules, or stored data changes. No enquiry was submitted in the synthetic proof.

## Speed

Uses existing translations, formatter and DataTable display-label support. No additional requests.

## Questions and gaps

The import dialog and proposal detail are outside this slice.
