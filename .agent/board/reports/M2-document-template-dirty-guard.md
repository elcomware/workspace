# M2 — Protect unsaved Document Studio template edits

## Change

Track the opened template baseline separately from the current authored fields. Closing an edited template asks for confirmation; cancelling keeps the current draft. Leaving the Studio with unsaved template edits uses the existing navigation/unload guard. While saving, opening, editing and closing are disabled. Nothing is added to local storage for template contents, and the existing separate draft recovery behavior is retained.

## Verification

- Actual red browser: enter a synthetic new shared template name, click Back to templates. The field disappears, no confirmation, no unexpected network requests or errors.
- Actual green browser at EN/light/1440 and FR/390: open a new template, enter a synthetic unsaved name, click Back. The localized confirm appears once. Dismissal keeps the exact entered name; accepting the second confirmation closes the editor. No document save or external request; no page errors. French text: « Ignorer les modifications non enregistrées du modèle ? ».
- Build, SSR and TypeScript passed. One additive translation key in both locales, preceding keys preserved. Full integrated local SQLite (current main with this candidate and the separate print fix) passed 769 tests, 24 expected skips, 17,770 assertions after restoring the isolated GD runtime; no application changes to repair that environment error.
- Exact source `added963763c70c66af4980ab2e395d5677e888a`: [hosted CI](https://github.com/elcomware/workspace/actions/runs/51335379248) completed successfully.

## Remaining

This protects the verified explicit Back-to-templates interaction and supplies the ordinary leave guard, not a full same-document back/forward recovery or concurrent save conflict policy. The latter requires a separate scope and real workflow tests. No real templates or private content were read, persisted or sent.
