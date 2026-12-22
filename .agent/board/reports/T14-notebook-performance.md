# T14 · Defer private notebook editor and remove chart runtime

The private notebook previously loaded the full ECharts and TipTap path before users chose to write. It now uses the existing accessible shared chart for the same real seven-day note counts and defers the existing rich editor until the explicit Write action. No new packages or lock files; the existing JSON note format, private recent notes, live refresh and save action remain.

## Measured

Actual client build before: notebook 905.10 kB minified / 299.13 kB gzip, plus a static 351.73 kB / 109.42 kB gzip shared dependency. After: initial notebook 2.74 kB / 1.29 kB gzip; separate lazy composer 407.58 kB / 130.04 kB gzip. The former ECharts runtime is not pulled into the notebook. These are asset sizes from the local build, not production network timing.

Actual isolated PostgreSQL/Chromium request capture verified no NotebookComposer request before Write, lazy request on keyboard Enter, editor focus, synthetic private note save and reload persistence, and French dark 390 without viewport overflow. Existing client/SSR build, whole TypeScript and scoped formatter/lint passed. No real user note or external access.

## Hosted regression correction

The first hosted suite found a privacy-test sentinel collision: the static global locale dictionary contained the generic label “Private notes”, identical to a deliberately private attachment fixture in the Portal phase test. There was no note or attachment data exposed by the notebook. The chart labels are now the shorter “Notes saved each day” and “Notes” within the explicitly private notebook heading. The Portal test assertion remains untouched; actual focused PhaseGateTest passed 107 assertions. No scope, data or save behavior changed.
