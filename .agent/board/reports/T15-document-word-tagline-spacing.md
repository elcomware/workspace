# T15 · Bring the small Word tagline closer to the wordmark

## What I did

The Word tagline now sits closer to the wordmark without getting larger or moving under the
crest. Only the official Word header changed, in
`Modules/Documents/resources/js/Components/document-export.ts`. The name and tagline use two
lines in one native Word paragraph. The Word-only logo raster discards transparent bottom
padding while keeping all artwork and one clear row. Chromium PDF, EML and custom stationery
rendering are unchanged.

## Checks

| Check                                      | Command or evidence                                                     | Result                                                                                                                                                                                     |
| ------------------------------------------ | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Types                                      | `npm run types:check`                                                   | `tsc --noEmit`, exit 0                                                                                                                                                                     |
| Scoped format/lint                         | `vp check Modules/Documents/resources/js/Components/document-export.ts` | `pass: All 1 file are correctly formatted`; `pass: Found no warnings or lint errors in 1 files`                                                                                            |
| Whitespace                                 | `git diff --check -- <changed source and report>`                       | Exit 0                                                                                                                                                                                     |
| Exact Chromium output and downloaded files | `run-document-word-tagline-spacing-qa.sh` on `documents-BGzwbIp7.js`    | Both EN/FR Classic/Band Chromium PDFs and DOCX files downloaded, no browser errors; actual EML download did not mutate or send.                                                            |
| Physical Writer and print measurements     | `document-word-tagline-spacing-proof.py` on the same immutable outputs  | Exit 0 for all eight PDF/Writer checks. Writer gap 4.75 pt FR / 4.88 pt EN, down from 10.13–10.25 pt; effective tagline size 6.78 pt. Chromium unchanged 2.62–2.75 pt, sizes 6.53–6.73 pt. |

Gap is between actual visible wordmark and tagline ink, excluding the white paper above the
Band, not a font bounding box. Writer still starts the tagline at x88.95 pt, directly below
the wordmark at x88.94 pt. The tagline ends at x154.67 pt FR / x150.83 pt EN, before the
wordmark's x161.68 pt. The existing physical footer remains separate.

## Screenshots

`workspace-resume-evidence/document-word-tagline-spacing-verify/writer/letter-fr-header.png`
and `writer/report-fr-header.png` are the actual Word downloads opened in Writer. Both were
visually inspected. The corresponding Chromium proof is in the same directory.

## Self-review against the guide

No new visual tokens or copy. The aligned tagline remains visibly smaller than the wordmark.
The shorter gap is not achieved by clipping the logo, overtightening the letters, or moving the
footer.

## Data

No saved records, company branding, letterheads, templates, migrations or owner data changed.
The proof used a fresh synthetic PostgreSQL workspace. No mail was sent.

## Speed

No extra app queries, dependencies or requests. Transparent pixels are checked only when
generating an official Word export, not during editing or on every preview.

## Questions and gaps

DOCX verified in Writer, not proprietary Word. The unchanged EML was validated as a downloaded
unsent MIME file, not opened in a mail client.
