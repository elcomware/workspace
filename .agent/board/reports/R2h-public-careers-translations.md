# R2h · Careers interface translations

## Delivered

- Replaced the local bilingual careers dictionary with canonical translation entries and
  shared `useT` for both careers page and vacancy interaction/form. The prior 60 Arabic
  translations are preserved exactly in an inactive draft locale reference; Arabic is not enabled.
- Added the previously missing length-error translation and localized role-specific accessible
  button names. Author-entered vacancy title, team, location, descriptions, criteria and custom
  stage sequence are shown exactly as published; a coincidental match to a UI translation no
  longer changes that text.
- Standard hiring stages are recognized by the existing People module's source-of-truth constant,
  exposed as a boolean in the existing public projection, and localized in the interface.
  Custom sequences remain verbatim. No additional query or migration.
- 42 new canonical entries per locale; public-only translation pack 490 keys.

## Verified

- Red: missing French length error, legacy local helper and missing standard-stage marker.
  Green: catalogue parity, draft reference preservation, both public locale maps and exact
  standard/custom stage projection. 25 focused tests / 419 assertions (including public
  application and offer tests), full frontend formatting/lint/types/client+SSR builds,
  scoped PHPStan and Pint pass.
- Actual native PHP, supervised SSR and Chromium with four synthetic vacancies created through
  the normal local People actions: EN/FR search/no matches, role detail, localized accessible
  action, form label, raw authored title and description, localized standard-stage labels and
  unchanged custom-stage sequence; 390px mobile width without horizontal overflow, zero page
  errors, no POST/application submission. French mobile screenshot inspected.
- Raw public dictionary EN 35,771 bytes / FR 39,037 bytes, not latency.

No workflows, lockfiles, migrations, live data, deployment or actual vacancy publication.
