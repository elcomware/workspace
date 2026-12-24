# R2k · Shared content editor translations

## Delivered

- Localized shared Catalogue and Publishing editor controls, help tips, validation messages,
  tabs, statuses, draft/version actions and accessibility labels using canonical staff keys.
  Compound messages use named placeholders; create/edit titles use complete natural phrases.
  Stable tab keys remain independent of localized labels and icons.
- Both target-language previews receive only seven canonical chrome labels per language on
  their relevant authenticated screens. Staff UI language and selected content language
  remain independent. Authored content stays as entered.
- 86 new canonical keys per locale (5,260 total); public-only catalogue remains 604 keys.

## Verified

- Red on old hardcoded editor controls, then green literal-key coverage and constrained
  preview map. 20 focused tests / 258 assertions, full frontend format/lint/types/client+SSR
  build, scoped PHPStan and Pint. Final visual grammar correction reran the tests and browser.
- Actual Chromium with isolated synthetic staff sign-in: French Catalogue offer editor with
  "Nouvelle offre", field labels and help controls; typing separate EN/FR draft titles and
  changing target language; French Publishing article editor switches preview title between
  Untitled and Sans titre, while staff chrome stays French. Seven-key preview map verified.
  No content saved or published. Desktop and phone screenshots captured; desktop inspected.

## Scope

Public interface and the shared legacy CMS editor translation cleanup complete for this
slice. Other staff screens (including older auth screen copy) remain candidates for the
owner's planned screen-by-screen review; do not present this as an exhaustive application
translation audit. No workflows, lockfiles, migrations, production records or deployments.
