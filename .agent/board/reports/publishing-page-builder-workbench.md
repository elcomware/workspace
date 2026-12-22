# Publishing · Page Builder entry

## What I did

The page entry now shows the active page title beside its actual draft/live state and a
searchable page chooser. The chooser uses the authored title in the Workspace language, falling
back to the available authored title. Pages are distinguishable by their existing address.
Existing live/preview/new actions align beside the context on desktop and stack below it on
phone. The existing Publish action remains the primary task on an active page.

A configured empty website now offers the genuine New page path to a manager. A viewer has no
creation or draft-preview action. An unconfigured website and a website without English enabled
show different, honest prerequisites with no invented setup action.

## Checks

- Publishing module/workspace SQLite: 13 passed, 442 assertions.
- Builder focused PostgreSQL: 5 passed, 213 assertions; foreign-key index audit found zero.
- Scoped PHPStan and Pint, whole project TypeScript, format/lint and production build passed.
- Exact base `13e5df654fbea37ce7d10e407cbe84254480ccdb`; four scoped source files plus separate
  French map. No routes, write permissions, workflow files or dependencies changed.

## Screenshots

Actual Chromium baseline verified the configured empty site was a dead end. Final EN1440 and
FR390 dark used only synthetic data and local traffic. Verified one shell h1, desktop actions
aligned with the page context, mobile stacked with no horizontal overflow, keyboard page chooser,
real preview iframe, manager first-draft creation and reload, and truthful viewer/no-site/no-English
states. French mobile also opened the localized create dialog, submitted a second synthetic draft,
and switched the actual preview device through Ordinateur, Tablette and Mobile with correct
pressed state; see `after-fr-new-page-390.png` and `after-fr-preview-devices-390.png`. See
`before-en1440.png`, `before-empty-en1440.png`, `after-en1440.png`,
`after-empty-en1440.png`, `after-fr-dark-390.png` and `chromium.log`.
French copy was loaded from the proposed catalog map in a disposable fixture.

## Self-review against the guide

Uses the existing Button and Combobox, Publishing color accent and shallow chiselled paper.
All state uses readable text with icons as optional reinforcement. The top status still reflects
the editor's existing draft/live comparisons; the new screen did not redefine publishing.
The existing document templates, preview file structure, canvas and inspector were not changed.

## Data

Creation readiness is an organization-scoped read of the first site and its enabled locales,
matching the existing creation site. No website was created in production, no page was published
and no external service was contacted. The scratch test used the existing create POST to make a
first draft, then reopened it from the independent browser.

## Speed

No new browser request for the summary or selectors; they use existing page props. Readiness
adds the first-site lookup for non-public organizations and one scoped enabled-locale lookup when a
site exists. No queries are added to other Publishing views.

## Questions and gaps

This is one Page Builder entry/empty-state slice, not a complete editor translation or Document
Studio change. Existing outline/editor controls outside this entry slice retain their prior
copy. A site without an English route cannot be initialized from this control; website setup is
separate and no fake setup action is shown. The separately reviewed page selector guard now warns before discarding unsaved edits, including when local draft storage is unavailable. See publishing-unsaved-switch.md for its evidence and scope. Browser Back, New page and leaving the workspace remain separate follow-ups.
