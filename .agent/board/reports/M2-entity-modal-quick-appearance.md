# M2 · Legal-entity dialog and quick appearance

## What I did

- `Modules/Access/resources/js/Components/access/AddEntityDialog.tsx` and its module stylesheet now use a native modal with initial legal-name focus, native tab containment, Escape and Cancel, and opener focus restoration. Existing field values, requirements, country/currency choices and create action are unchanged.
- `resources/js/hooks/use-appearance.tsx`, account menu and Appearance settings retain the explicit local quick theme by account, without saving the account. Explicit Save continues to persist the existing preference payload, then clears unchanged local override. Added one paired EN/FR help key.

## Checks

- Exact source `a2925f90cae127966c0613f2de6f7369e2a082a8`: [hosted CI 51358110220](https://github.com/elcomware/workspace/actions/runs/51358110220), job `ci` completed with conclusion `success`. All steps successful, including build, VP, TypeScript, PHPStan, Pint, module isolation, token audit, parallel Pest, fresh PostgreSQL migrations/seeders and media doctor.
- Local: `npm run types:check` exit 0; `npm run build:ssr` exit 0. Scoped VP: `pass: All 7 files are correctly formatted`; `pass: Found no warnings or lint errors in 4 files`. Unscoped local VP detected formatting in 19 untracked recovery/proof files, not product source; the clean hosted full VP passed.
- Focused Preferences and TranslationKeys Pest: `{"tool":"pest","result":"passed","tests":9,"passed":9,"assertions":199,"duration_ms":3018}`. Tokenizer for changed CSS: `TOTAL {} dry run`.
- Actual synthetic PostgreSQL + PHP + SSR: 12/12 EN/FR × 1440/1180/390 × light/dark. Each legal-entity modal centered within viewport, focus initially on name, repeated Tab, Escape/Cancel restored opener. Quick theme preserved through account preferences and reload, zero preference PATCH requests. No unexpected writes, JS or SSR errors.
- Separate positive actual settings workflow: System responds to emulated dark/light; unsaved settings preview does not replace explicit device choice on reentry; exactly one explicit Save updates account, clears override and fresh context reads saved Dark. Initial harness assertion was before hydration; retry waited for selected control and passed.

## Screenshots

All 12 captures inspected on three contact sheets at 1440, 1180 and 390. Synthetic data only; retained as local QA evidence rather than committed browser images. No clipping or horizontal overflow (dialog 576 px desktop and 358 px on 390).

## Self-review against the guide

Shared Buttons/Combobox retained; native modal uses existing tokens, no new hardcoded colors or repeated navigation. Independent review confirmed Combobox popups mount within the dialog and found no ordinary UX blocker. Existing generic localStorage initialization still assumes storage is available; no claim of full storage-denial support.

## Data

No migration, seed change, actual entity creation or external provider. Explicit preference save only in disposable synthetic fixture. Nothing run on owner's database.

## Speed

No new database query, index, queue, cache or external request; local quick appearance requires no network write. No performance claim.

## Questions and gaps

This is scoped UI acceptance, not the full M2 or M6 sign-off. Actual hosting, publication and other previously documented gates remain separate.
