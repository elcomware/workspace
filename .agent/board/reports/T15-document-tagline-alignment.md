# T15 · Align the official document tagline with the wordmark

## What I did

The bilingual tagline starts directly under the first letter of the Elcomware wordmark and
ends before its last letter. It does not sit beneath the crest. The logo remains intact, and
the approved English and French text is unchanged.

- `document-brand.ts` records the measured geometry shared by the official horizontal artwork.
- `documents/index.tsx` and `document-studio.css` place the existing tagline below the vector
  wordmark in the preview and physical PDF.
- `document-export.ts` derives the Word native-text tab stop from the embedded image's actual
  width. The official picture uses explicit zero inline distances so Word/Writer do not add
  left inset. Unsent HTML email uses the same proportional offset beside its embedded image.
  Custom and non-owner artwork retains its existing behavior.

## Checks

| Check                               | Command                                                                                                    | Real output                                                                                                                                                                             |
| ----------------------------------- | ---------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Types                               | `npm run types:check`                                                                                      | `tsc --noEmit`; exit 0                                                                                                                                                                  |
| Scoped format/lint                  | `vp check` on the three edited TS/TSX files and one CSS file                                               | `pass: All 4 files are correctly formatted`; `pass: Found no warnings or lint errors in 3 files`                                                                                        |
| Whitespace                          | `git diff --check -- Modules/Documents <report>`                                                           | Exit 0                                                                                                                                                                                  |
| Real responsive preview/A4/Word/EML | `bash workspace-resume-evidence/run-document-tagline-alignment-qa.sh` on immutable `documents-F2RC7cgn.js` | Both languages in Classic and Band passed; French preview fit at 320/390/1440; real DOCX opened in Writer; downloaded EML marked unsent; no mutating mail request or JS errors, exit 0. |

Physical A4 measured x coordinates in points, from the left edge:

| Renderer and layout              |     Wordmark |      Tagline |
| -------------------------------- | -----------: | -----------: |
| Chromium Classic, both languages | 79.88–152.42 | 80.39–147.98 |
| Chromium Band, both languages    | 95.62–168.17 | 96.14–163.73 |
| Writer, Classic/Band English     | 88.94–161.68 | 88.95–150.83 |
| Writer, Classic/Band French      | 88.94–161.68 | 88.95–154.67 |

## Screenshots

`workspace-resume-evidence/document-tagline-final-verify/` contains both real French A4 header
crops, their Word/Writer versions, source PDFs and DOCX files, and the responsive montage. I
inspected the full wordmark, gap between the two lines, left edge, end and intact crest in the
French Classic and Band PDF and Writer crops.

## Self-review against the guide

No new controls, colors or brand copy. The previous crest-start alignment and default OOXML
picture inset were measured and replaced, not visually approximated with a page margin.

## Data

No changes to persisted draft text, branding settings, templates, migrations, or owner data.
Proof used isolated PostgreSQL and synthetic previews/downloads. No email was sent.

## Speed

No new app queries, requests or dependencies. The same logo asset is used and only its geometry
and native Word text position changed.

## Questions and gaps

Chromium and LibreOffice Writer tested; proprietary Microsoft Word and mail clients were not
tested. EML inspection verified the actual MIME-embedded logo, official tagline, alignment
offset and unsent marker, not the layout of any particular email app.
