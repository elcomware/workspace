# P2 · Review template authoring and rich text

## Scope

Complete the assessment template authoring experience, using the immutable version core. A manager can browse the catalogue, create or edit a draft, set bilingual names and labels, questions and sections, reviewer/section/question weights, scoring, N/A policy and publish a version. Published history is read-only; starting a new version preserves the previous snapshot.

## Implementation

- Protected tenant-scoped catalogue, draft, update and publish routes; catalogue projects limited metadata fields only, and only selected template loads its definition. Uses existing shell, table, controls and translations. No duplicate workspace navigation.
- Responsive section/question outline, contextual save and version controls, all six answer types, exact choice combinations, numeric ranges, human rubrics and score weights. French and English labels; no external rich-text dependencies added.
- Rich-text sample editor uses existing Tiptap with bold, italic, underline, heading, links and ordered/unordered lists. Server validates a bounded allowlist of JSON nodes/marks and safe link schemes, returns canonical data; preview does not create employee assessment answers.

## Verification

- SQLite: five workspace/rich-text tests, 89 assertions. PostgreSQL: ten core/workspace/rich-text tests, 139 assertions. Catalogue metadata query count one for both 25 and 500 records; no unrelated full definitions.
- Actual simultaneous PostgreSQL publication: one published version and one stale attempt; one version, one audit event, draft revision 2 and draft cleared.
- Actual loopback Chromium with disposable synthetic account and PostgreSQL: created bilingual template, edited rich text with bold, italic, underline, link, bullet and numbered list, validated real structured JSON, edited an exact multiple-choice scoring combination, published version 1, published revised version 2, reopened earlier version unchanged. English desktop 1440 and French dark phone checked; no horizontal overflow. Screenshots reviewed; dense outline, compact role weights and sticky save corrected during walkthrough.
- Frontend formatting/lint, TypeScript and production bundle passed. Hosted exact-commit checks and independent review remain required before merge.

## Remaining

P3 contribution definitions and validations; P4 authoritative indicator rollups; P5 actual reviewer responses and weighted grading; P6 human calibration and development; P7 end-to-end evidence. No actual staff assessment or automatic grade is created by the template sample editor. Catalogue pagination and browser history/question-type change discard behavior remain follow-up verification items; one query does not imply bounded row count.
