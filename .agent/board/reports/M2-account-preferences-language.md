# M2 · Account preferences and bilingual account shell

## Scope

Preferences page and the shared account settings header/tabs. Use compact established chiseled controls and help tips. Translate generated copy in English and French, retain canonical locale, IANA timezone, preference values and authored member/organisation names. No change to account authorization, settings request validation or other settings page bodies.

## Changes

- Four native selects replaced with established searchable Combobox controls; localized names, suggestions and values, aligned fields, two help tips, compact theme controls, proper shared primary save button.
- Locale menu changes refresh the regional choice without duplicating navigation controls; saved account theme is applied when opening preferences, including a fresh browser with default light. Explicit preview changes remain visible and are saved through the existing preferences request. No new preference API.
- Preview uses user's chosen regional formatting and IANA timezone, actual organisation currency instead of hardcoded FCFA; localized account shell, tabs and breadcrumb fallback. French account settings no longer show an English duplicate Workspace breadcrumb.
- Preserve the existing account role and organisation names as authored data, not machine-translated labels.

## Verification

- Initial actual browser French heading regression failed before implementation; native selects and English settings captions visible.
- Actual seeded PostgreSQL desktop/tablet/phone Chromium, production client and SSR: 12 EN/FR × 1440/1180/390 × light/dark combinations, screenshots inspected. All four shared choices, no native select, no horizontal page overflow; localized breadcrumb and search/help accessible.
- Actual browser keyboard focus opens help tip, Escape dismisses, arrow opens timezone search, filtering to Accra and Enter selects. Save dark theme, timezone, 12-hour format and badge visibility; reload and assert values persisted. Independent review identified fresh-browser saved theme overwrite risk; corrected and reran from blank browser context, saved only timezone while saved dark remained selected/applied, then reload confirmed preserved. Restore seeded light/Lome/24-hour/show indicator and reload.
- Local full backend tests 547 (529 passed, 18 expected skips), 10,385 assertions, Pint/PHPStan, frontend check/types/SSR build. Exact hosted CI and independent exact review required.

## Remaining

Profile, security, session bodies and other account/invitation workflows remain separate M2/T15 acceptance work. A settings read and preference save is not verification of 2FA, session revocation or invitation acceptance.
