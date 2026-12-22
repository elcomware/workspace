## What I did

- Updated the existing Country rules page, pack details, reference chips and review form in `Modules/Jurisdictions/resources/{js,css}`. The legal entity picker carries its context into pack selection. Changing entity lets the server choose the appropriate pack.
- Replaced the editable verifier name with the selected entity/pack, source citation, start date and optional end date. The actual signed-in actor is recorded by the server. The native modal traps focus, handles Escape and presents validation feedback.
- Latest entity review shows the source and dates, flags changed app references, and is visually separate from the global reference status. Prior reviews stay in the backend record; this screen deliberately shows only the latest. Recorded review does not establish legal compliance.
- Passed the English/French text keys to root for the shared catalogs; no direct catalog edits in this UI lane.

## Checks

- `npm run types:check`: exit 0 on the complete repo.
- `git diff --check -- Modules/Jurisdictions/resources`: exit 0.
- Synthetic Chromium verification, log in this evidence directory: the 1440px desktop owner submits the real POST and sees persisted source, then switches to Benin without carrying over the Togo review. A French 390px Finance Officer sees the review, no write action, no overflow and no JavaScript exception, with the DOM confirmed dark. The rebuilt 390×844 modal was centered at x17/y220.828 (356×402.344) and keyboard-dismissible, without overriding compiled CSS.
- This lane did not rerun whole-repository PHP/UI gates or real owner production checks. See backend handoff separately for disposable PostgreSQL integration coverage.

## Screenshots

- `owner-1440.png`: persisted Togo example and reference status.
- `owner-dialog-390.png`: centered phone review form.
- `finance-390-fr-dark.png`: French dark-mode review evidence, without editing actions.

## Self-review against the guide

Shared Button, Panel, Combobox, formatting and tokens; native labelled dialog and form controls. The form submits just the selected entity ID, source citation and date interval; no invented approval, accountant name, tax value, or external source lookup.

## Data

Only a new scratch SQLite fixture, fictional entities/account holders and local Chromium; no owner data, no production mail, no rule/registry mutation by the UI.

## Speed

Entity selection uses an existing scoped Inertia route; the UI introduces no background polling, requests or additional dependencies. No timing or query-budget claims are made.

## Questions and gaps

No history browsing, tax or payroll enforcement, or statutory certification is implied. Browser coverage is Chromium only. Date input editing uses the browser's native calendar and can follow the browser/OS setting.
