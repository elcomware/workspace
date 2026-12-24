# R2i · Public navigation, metadata and fallback translations

## Delivered

- Canonical translated public page titles/descriptions through a route-owned React hook and
  pure metadata helper. Authored CMS content and detail metadata keep their existing precedence.
- Converted fixed public menu actions, rail labels, footer links and missing-page messages.
  The configured bilingual menu remains authored data; English/Français language-choice labels
  stay in their own language. A contact title uses the distinct public Project request key.
- 40 new entries per locale, 531 public-only keys. No route, canonical URL or persisted data change.

## Verified

- Red on missing keys and inline bilingual source; green both route dictionaries, static key
  coverage and existing language/SEO/website/publishing behavior. 36 focused tests / 895 assertions,
  full frontend format/lint, TypeScript, client/SSR builds and scoped Pint pass.
- Actual local PHP, supervised SSR and Chromium: eight EN/FR home, contact, unknown-route
  and CMS missing-page responses. Initial SSR title and hydrated document title match,
  canonical preserved, desktop menu and mobile menu controls exercised, localized 404 and
  CMS fallback shown, no horizontal overflow at 390px, no page errors.
- Raw public dictionary 40,579 bytes EN / 44,192 bytes FR. Not a latency measure.
- French mobile screenshot inspected with empty synthetic CMS assets; full editorial imagery
  and owner content review remain separate.

No workflows, lockfiles, migrations, deployments or live data changes.
