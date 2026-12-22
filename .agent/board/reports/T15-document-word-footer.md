# T15 · Repeat the physical Word footer and translate document metadata

## What I did

- `Modules/Documents/resources/js/Components/document-export.ts` puts the existing authored
  footer in native Word stationery rather than the last paragraph of the document. Word can
  now repeat it on physical pages, including after a manual break. Blank footers remain blank;
  line breaks and punctuation are preserved.
- `Modules/Documents/resources/js/Pages/documents/index.tsx` passes the active-language
  document type label to Word export. A French report now says « Rapport » in the Word
  metadata. It does not translate the author's text.
- The official logo/tagline alignment and Chromium PDF pagination were not changed. EML
  download remains a local unsent draft operation.

## Checks

| Check                      | Command                                                                                              | Real output                                                                                                                                                                                            |
| -------------------------- | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Types                      | `npm run types:check`                                                                                | `tsc --noEmit`, exit 0                                                                                                                                                                                 |
| Scoped format/lint         | `vp check Modules/Documents/resources/js/{Components/document-export.ts,Pages/documents/index.tsx}`  | `pass: Found no warnings or lint errors in 2 files`                                                                                                                                                    |
| Whitespace                 | `git diff --check -- Modules/Documents <report>`                                                     | Exit 0                                                                                                                                                                                                 |
| Actual Chromium and Writer | `bash workspace-resume-evidence/run-document-word-footer-qa.sh` on immutable `documents-B02sbjur.js` | Exit 0. Writer rendered 4 A4 pages with the official footer once per page at y=798.86 pt; page 2 verified the manual break and later breaks flowed naturally. `Rapport` appeared in the Word metadata. |
| Custom and blank           | Same exact browser/Writer command                                                                    | 5 A4 pages retained the exact authored custom multiline footer including `<`, `>` and `&`; 5 intentionally blank pages showed no injected footer.                                                      |
| Unsent mail file           | Same actual browser command and parse of the saved MIME file                                         | `X-Unsent: 1`, actual CID logo, French tagline/body/footer and both HTML/plain parts; no mutating browser request or JS error.                                                                         |

This report does not substitute for whole-repository hosted checks.

## Screenshots

`workspace-resume-evidence/document-word-footer-verify/` contains the downloaded Word files,
their Writer-rendered PDFs, `word-report-header.png`, `all-four-word-footers.png`, and
`custom-footer-final-page.png`. I visually checked the report header, the repeated footer
and the multiline custom footer. The official header remains aligned; footers sit below body
text without overlap.

## Self-review against the guide

No new control, visual token, brand wording or footer copy. The new default Word footer part
honors both authored and empty values; the email file remains unsent.

## Data

No backend changes, migrations or production activity. The proof used synthetic letterheads
in a fresh disposable PostgreSQL workspace only.

## Speed

No additional queries or requests. Word export adds one small footer part when nonblank; no
new dependency.

## Questions and gaps

Downloaded DOCX was opened in LibreOffice Writer. Microsoft Word itself and individual mail
clients were not run. Chromium PDF footer behavior is unchanged and is not presented as
identical to Word pagination.
