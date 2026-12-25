# L3e2 — Programme, lesson and translation authoring

## Result

- References 03, 05 and 14: actual root artwork, programme counts, compact searchable hierarchy with status icons and child counts, resizable outline, lesson content and right-side inspector, translated side-by-side content and version-pinned media.
- Author settings include actual saved pedagogy framework, explicit or calculated duration, competency labels and existing learning outcomes. They are frozen in a reviewed release and visible as actual lesson duration in the learner outline. Rich editor supports legacy plain notes without changing format until edited.
- Preview is scoped to the exact saved node, locale, revision and resource. Staff permission is checked before access and streaming; private media only. Copying source for translation preserves only legitimate same-node source version pins.
- Remaining fidelity differences: no prerequisite gates, optional-lesson completion policy or independent Bloom-level field; no controls falsely imply they exist. Existing outcome/stage editor remains on its teaching tab. The reference uses a wider outline and imaginary larger curriculum; the actual seeded root has one module and three lessons. The actual center content is editable and uses a private video rather than a copy of the mockup. These rows remain partial until the remaining design and learning-policy gaps are resolved.

## Verification

- SQLite full suite 1,026 passed, 23,388 assertions, 126 skipped.
- Fresh PostgreSQL: 40 passed, 1,949 assertions; zero missing foreign-key indexes.
- PHPStan, Pint, TypeScript, formatting/lint, build SSR, catalogue parity and module isolation passed.
- Real local synthetic browser: searched and selected a lesson, changed teaching framework and estimated duration, added competency, edited rich notes, saved/reloaded/reviewed, decoded private video, and copied source translation with existing pinned media. Twelve English/French light/dark views at 1440, 1180 and 390 px without horizontal overflow or page errors. Full three-pair raster/app comparison reviewed privately; not pixel-equivalent yet.
- Private screenshots: local evidence directory learning-L3e2-author; no private mockup or screenshot added to the public repository. No live deployment or production data.
