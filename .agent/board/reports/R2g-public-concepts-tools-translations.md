# R2g · Concept and tool component translations

## Delivered

- Moved 169 bilingual calls (165 distinct keys) in concepts, identity questionnaire and
  letterhead designer React components to shared translations. 144 new entries in three
  domain catalogues. Public-only transfer now contains 430 keys; existing CMS data is intact.
- Reused equivalent canonical French labels. The questionnaire uses the distinct Mission
  key instead of confusing the public mission question with staff Strategy purpose semantics.
- No changes to questionnaire logic, letterhead layout, print output, or stored user data.

## Verified

- Red missing public keys/local helpers; green coverage for all 165 component keys in
  both route-owned maps. Generator check, 22 focused tests / 386 assertions, full front-end
  format/lint, TypeScript, client and SSR builds, scoped Pint pass.
- Actual local PHP, supervised SSR and Chromium across English/French concept studio, identity
  questionnaire and letterhead designer (six pages): local questionnaire step progression,
  synthetic letterhead name/body live preview, mobile 390 without overflow, zero page errors
  and no POST calls. Inspected French mobile questionnaire and desktop letterhead screenshots.
- Raw public dictionary 31,113 bytes EN / 33,854 bytes FR, versus the full prior staff
  dictionary of about 278 KB. Not a latency measurement.
- Print/PDF quality remains R6, not verified by this translation-only slice.

## Remaining

Translate dynamic DOM tool messages and remaining public directory, careers, stage, metadata
and other inline UI text through the shared mechanism. No workflow, lockfile, migration,
deployment or live data changes.
