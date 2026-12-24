# R2e · Home and service planner translations

## Delivered

- Moved home and pricing/planner local bilingual functions and the offline message to canonical
  shared translations. 65 unique interface keys, 60 new entries per locale, 168 keys in the
  public-only pack. Equivalent shared French wording is reused; authored CMS content, pricing
  and selected-offer behavior are unchanged.

## Verified

- Red: missing service-planner translation and local bilingual function coverage. Green:
  all 65 literal keys are included in both route-owned public dictionaries.
- Catalogue compiler check, 20 focused tests / 368 assertions, full frontend formatting/lint,
  TypeScript, client and SSR builds, scoped Pint passed.
- Actual local PHP, supervised SSR and Chromium against the isolated synthetic offer fixture:
  both EN/FR pricing pages, selection toggle, quote-only estimate and home hydration,
  responsive width 390 (no horizontal overflow) and zero page errors. No external requests
  or form submissions. French mobile planner screenshot inspected.
- Raw public dictionary 9,593 bytes EN / 10,342 bytes FR. Not a latency measurement.

## Remaining

Continue converting the remaining public interior, concept, tool, directory and careers
interface labels. Preserve separate authored content and the public/staff locale isolation.
No workflow, lockfile, migrations, deployment or live data changes.
