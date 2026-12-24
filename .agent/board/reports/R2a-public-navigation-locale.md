## What I did

Established the public-route language boundary before migrating more website copy. The explicit `/en/` or `/fr/` URL now owns the public page's translation catalogue and the validation language of its contact/careers forms. The private workspace continues to use the saved account preference. The root locale redirect and content routes are unchanged.

- `PublicSiteTranslations` selects the 11 navigation/brand keys from the existing canonical Laravel dictionaries. No duplicate translation source. Inertia reuses the small catalogue per public locale and content version, separately from the staff catalogue.
- Converted SiteLayout, locale picker and logo/tagline to the common `useT` helper, updating direct callers in public, staff and client invitation screens.
- Added six missing bilingual entries and focused route/transfer/validation tests.

## Checks

- Red tests demonstrated the real mismatched public shared locale (expected `fr`, received `en`) and English validation on the French contact route. Green: 2 tests, 34 assertions; related translation, transfer and cache tests passed (12 tests, 208 assertions).
- Actual client/SSR build: `✓ built in 4.02s` and `✓ built in 3.32s`. Initial TypeScript flagged two direct invitation logo callers, corrected; rerun exit 0.
- Full frontend check: `pass: All 1063 files are correctly formatted (986ms, 9 threads)`; `pass: Found no warnings or lint errors in 477 files (632ms, 9 threads)`.
- Scoped PHPStan: `{"tool":"phpstan","result":"passed","errors":0}`. Pint passed; xmod `0 refs`; clean diff.
- Actual Chromium 156 on disposable local SQLite and live PHP/Node SSR: English-browser French URL has French shared locale and navigation, English URL English, logo tagline matched both. Tests exercised locale switching, back/forward, dark theme and French phone menu; zero page errors and no horizontal overflow at 390 px. Initial HTML contained server-rendered main/labels. No real CMS content, mail, provider or user account was touched.
- Actual raw HTTP body size from the same private fixture, fresh requests with English browser (not gzip or latency measurements):

| Page    | Before dictionary bytes / keys | After dictionary bytes / keys | Before / after Inertia JSON | Before / after SSR HTML |
| ------- | ------------------------------ | ----------------------------- | --------------------------- | ----------------------- |
| English | 277,923 / 4,646                | 315 / 11                      | 280,299 / 1,673             | 377,268 / 99,610        |
| French  | 277,923 / 4,646 (English)      | 333 / 11                      | 280,299 / 1,711             | 378,565 / 100,925       |

- Hosted full-repository CI pending for this PR.

## Screenshots

Actual captures inspected: `r2a-en-desktop-dark.png` (1440 px), `r2a-fr-phone-menu.png` (390 px), from the isolated browser test. Nav and logo showed the intended language; the empty synthetic site has no approved CMS media and the hero image is not a launch-media proof. No visual redesign in this slice.

## Self-review against the guide

Reuse the existing design components and tokens; no invented styles or language-specific JSX strings in the converted navigation and logo. Locale selection is explicit from the URL, not guessed from the user account on public pages. The existing English sentences remain canonical keys until the domain-file migration.

## Data

None. No migrations, seeders, production records, live site changes or outbound submissions. Contact tests used only invalid empty input.

## Speed

Initial uncompressed public HTML about 74% smaller and Inertia JSON about 99.4% smaller on the same local fixture. No performance or actual network latency claim. Staff still retains the existing cached complete dictionary; public navigation gets a distinct versioned once prop.

## Questions and gaps

This is the pilot boundary, not conversion of all website content or every locale. Remaining public copy, authored menu/CMS content, document-specific tagline and plural rules need separate review. Grouped canonical source files are the next R2 slice; do not enable third-locale routes until complete supported locale rules and translations are verified.
