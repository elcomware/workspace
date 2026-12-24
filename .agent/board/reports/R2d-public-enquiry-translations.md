# R2d · Public contact and offers interface translations

## Delivered

- Moved contact and offer-detail component copy and dynamic quote/remove/saving labels to
  canonical translation keys. 69 unique interface keys, 49 new catalogue entries per locale.
  The public route catalogue contains 105 keys; shared wording is reused without changing staff
  translations. Offer content, live prices, URL attribution and enquiry validation are unchanged.
- The public contact eyebrow is now "Project request" / "Demande de projet" rather than reusing
  the staff "Project brief" key with a conflicting French meaning. For equivalent shared labels
  the existing shorter French copy is used (e.g. "Courriel", "Après livraison").

## Verified

- Red: the contact route catalogue lacked the new key and the components still used local
  bilingual helpers. Green: both locale packs contain all 69 interface keys; the existing
  public and staff locale isolation and catalogue generation checks remain intact.
- 19 focused tests, 359 assertions, including the published-offer alias tests. Full frontend
  format/lint, TypeScript, client/SSR builds and scoped Pint passed.
- Actual local PHP, supervised SSR and Chromium on a separate synthetic SQLite database:
  published a test offer via the normal catalogue action; opened both EN/FR offer details,
  followed the exact offer link to Contact, opened the estimate, verified quote-only label,
  removed the offer, and verified client-side required-field validation. Mobile width 390
  with no horizontal overflow, no page errors and no POST requests (browser prevented writes).
  Final raw public dictionary size: 5,633 bytes EN / 6,147 bytes FR. Not a latency measurement.
- Inspected French mobile screenshot and shortened the duplicate eyebrow; reran both languages.

## Remaining

Continue converting the remaining public presentation and tool strings. Authored offer/CMS content
is not translated by this change. No lockfiles, workflows, migrations, live data or deployment changes.
