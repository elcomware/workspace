# R2j · Stage tool translations and locale-consistent formatting

## Delivered

- Converted 83 stage phrase identifiers to one locale-neutral key map and canonical translations.
  Both React and the existing DOM planner read the same translated labels. Earlier Arabic
  glossary preserved as inactive reference (83 original entries; no language enabled).
- 69 new entries per locale; 604 public-only keys; 5,174 keys per complete locale.
  Identical shared labels reuse existing keys. The attach-plan action keeps its distinct meaning.
- Public money/date formatters now use the same route locale in initial SSR, React and DOM
  values (including planner, brief and discovery totals). No numerical, pricing or business
  calculation changes.

## Verified

- Red: missing stage key map and public phrase coverage; green across both locales.
  Currency check also exposed the pre-existing SSR/DOM format mismatch; common cached
  route formatter now removes it. Catalogue check, 38 focused tests / 909 assertions,
  full npm format/lint/types/build, scoped Pint; after final article-date cleanup, repeated
  types/SSR build and 23 route/SEO/translation tests / 544 assertions.
- Actual local PHP, supervised SSR and Chromium: EN/FR workflow sample generates three
  translated steps, reads synthetic priced catalogue, uses correctly localized quote total,
  transfers private synthetic plan to Contact, opens launch checklist and displays localized
  prices (also matching SSR on actual published test offer). Mobile at 390 without horizontal
  overflow, no page errors, no POST. French screenshot inspected.
- Raw public dictionary 46,211 bytes EN / 50,395 bytes FR, down from the original full
  dictionary of about 278 KB; this is not a latency measurement.
- Remaining locale choices in data adapters/filenames select the authored content/locale;
  there are no local bilingual public interface translation functions left in the stage
  tool. Staff CMS interface review remains separate.

No workflow, lockfile, migrations, real data, actual publication or deployment changes.
