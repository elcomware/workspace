# T15 · Document Studio starters and official stationery

## What I did

French now seeds French example titles, text and closings when starting from any of the eight
built-in document formats. English defaults did not change. The examples live with Document
Studio, not in the catalogue sent to all Workspace pages.

- `Modules/Documents/resources/js/Components/document-brand.ts` holds the format-keyed sample
  copy and only returns it for a real built-in template.
- `Modules/Documents/resources/js/Pages/documents/index.tsx` applies the defaults once on new
  draft creation. Workflow handoffs keep the supplied title and body and apply only the system
  closing. Saved revisions and team templates are not translated or rewritten when opened.
- New built-in Elcomware drafts use the canonical horizontal logo (inverse on dark bands),
  organisation name when distinct from the wordmark, and agreed short tagline: “Built for how
  you work” / « Pensé pour votre métier ». The draft snapshot stores the selected tagline.
  Preview, A4 print and Word display it. Existing customised stationery is not overwritten.
- `document-export.ts` embeds the actual logo in Word and in the unsent EML export. The layout
  adjustments are local to `document-studio.css`. Studio’s data and save controller carry the
  owner scope; `DocumentStudioStationeryTest.php` exercises the distinction.

## Checks

| Check                                     | Command                                                                                                                       | Real final output line                                                                                                                                                                                                                                                         |
| ----------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Types                                     | `npm run types:check`                                                                                                         | `tsc --noEmit`, exit 0                                                                                                                                                                                                                                                         |
| Format/lint                               | `node_modules/.bin/vp check <three Documents client files and document-studio.css>`                                           | `pass: All 4 files are correctly formatted`; `pass: Found no warnings or lint errors in 3 files`                                                                                                                                                                               |
| Whitespace                                | `git diff --check -- Modules/Documents .agent/board/reports/T15-document-starter-language.md`                                 | No output, exit 0                                                                                                                                                                                                                                                              |
| Exact client and SSR build                | `npm run build:ssr`                                                                                                           | Final client `✓ built in 3.88s`; SSR `✓ built in 3.59s`                                                                                                                                                                                                                        |
| Baseline browser reproduction             | `bash workspace-resume-evidence/run-document-starter-locale-qa.sh` on the previous bundle                                     | `Actual: Confirming our next steps`, expected `Confirmation de nos prochaines étapes`; exit 1                                                                                                                                                                                  |
| Fresh isolated PostgreSQL + real Chromium | Same command before branding on `documents-CFzf4-N7.js`; repeated with `EXPECT_STATIONERY=1` on final `documents-CulW2DNV.js` | All 8 EN/FR title, body and closing defaults passed; identical merge tokens and Markdown. French publication saved and reopened under EN unchanged; saved same-name custom template stayed authored; French handoff changed only its system closing. Zero page errors, exit 0. |
| Owner/tenant scope and saved branding     | `php vendor/bin/pest Modules/Documents/tests/Feature/DocumentStudio{Stationery,Handoff}Test.php`                              | PostgreSQL: 4 passed, 159 assertions in 3077 ms; SQLite: 4 passed, 159 in 2285 ms                                                                                                                                                                                              |
| Scoped PHP checks                         | `php vendor/bin/pint` and `php vendor/bin/phpstan analyse` on changed PHP                                                     | `{"tool":"pint","result":"passed"}`; `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                                                                         |
| Physical documents                        | Branded Chrome walkthrough, PDF inspection, then actual downloaded DOCX opened and rendered in LibreOffice Writer             | Chrome: both layouts 594.96×841.92 pt, full wordmark with crop margin, one native French footer at y=786.48 pt. Word: 392×51 px embedded logo, accessible name, Writer-rendered 595.30×841.89 pt A4.                                                                           |

Whole-repository hosted checks are not reported here as passed.

## Screenshots

`workspace-resume-evidence/document-stationery-final-verify/index.html` shows the live French
publication starter at 1440, 1180, 390 and 320 px in both light and dark, two actual first-page
A4 header crops and a Word file opened in Writer. All were visually inspected; the browser
found no horizontal page overflow. The PDF crop and embedded Word image both show the full
Elcomware wordmark, with no duplicate text and the short approved tagline. The French
marketing footer uses the public site's existing “Des solutions sur mesure pour mieux travailler.”
Pre-header starter-only captures remain in `document-starter-locale-verify`.

## Self-review against the guide

No new UI controls, brand tokens or footer pagination behavior. The translated payroll starter contains placeholder
fields only, with no pay rates or statutory claims. Existing merge tokens, Markdown and authored
content stay intact.

## Data

No migrations, seeder changes or production database operations. An isolated scratch PostgreSQL
app was seeded and used to save a synthetic publication and a custom team template. The tagline
is an optional value in the existing document snapshot, validated for the configured owner.
No existing draft or team stationery was changed. Nothing was sent or published.

## Speed

No new requests, queries, indexes, queue work or dependency. Sample strings load with the
Document Studio page chunk.

## Questions and gaps

Verified in Chromium. The existing global language change remounts page state; this work does
not add unsaved draft recovery across that remount. It does not change saved revision wording,
team templates or print pagination.
