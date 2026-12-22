# T13 · Landing starter and bilingual search description

## What I did

- The existing New Page dialog offers a Landing page starter. It creates a
  normal custom draft with an empty editable intro and one bilingual Contact
  callout. No invented claims, testimonials, prices, photos, or tracking.
- Search description in the custom-page inspector is editable per existing
  English/French language route, with concise help. Omitted keys preserve
  the latest description under the existing revision lock. Explicit empty
  clears that language only. A draft cannot change the previous publication;
  other languages are untouched. The standard published Head uses the
  existing version field, with no new schema or public route.
- Scoped source: PageBuilderController, SavePageLayout, SaveDraftRevision,
  PageBuilderScreenData, and pages-screen.tsx. Added LandingPageDescriptionTest.
  Supplied paired additive EN/FR translation maps separately. Exact base:
  04ac52d829f90a06725ea2e4415d73bb1a3465e8.

## Checks

| Check                                     | Result                                                                                                                                                                                                                                        |
| ----------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Regression baseline, SQLite               | Expected pageBuilder.pages.0.draft.description; field does not exist                                                                                                                                                                          |
| Publishing + Public SEO, SQLite           | 10 tests passed, 438 assertions                                                                                                                                                                                                               |
| Publishing + Public SEO, PostgreSQL 17.12 | 10 tests passed, 438 assertions                                                                                                                                                                                                               |
| Scoped PHP and frontend                   | PHPStan zero errors, Pint clean, Vite+ format/lint clean                                                                                                                                                                                      |
| Client and SSR                            | TypeScript and both builds exited 0                                                                                                                                                                                                           |
| Chromium synthetic workflow               | Created starter; saved/reloaded bilingual draft; anonymous draft 404; published EN/FR each had edited description and exactly one content Contact CTA; editor emitted only create, draft and publish writes; no page errors or phone overflow |
| Raw initial HTML                          | Existing SSR explicitly enabled in local proof: EN and FR each had exactly one expected meta description before JavaScript                                                                                                                    |
| No enquiries                              | Disposable PostgreSQL enquiry count remained 0                                                                                                                                                                                                |

The regression verifies validation, permission and other-organization rejection;
omitted sibling; explicit clear; untouched Arabic; and immutable previously
published description. No whole-repository test or production deployment is claimed.

## Screenshots

workspace-resume-evidence/t13-landing-starter-description/index.html:
starter dialog, bilingual editor at 1440, and anonymous EN and FR public
pages at 390. Organization and content were synthetic.

## Self-review against the guide

Reused create modal, language controls, CTA and HelpTip, with localized
accessible button name. Existing write scopes and public nav remain
unchanged. Only actual changed description keys are sent from the client
and no descriptions are copied into other languages.

## Data

No new migration, seeder, outbound mail, lead or analytics event.
Published-page proof used only a disposable local synthetic site.

## Speed

No background jobs, external calls, extra writes or read queries. The
optional description was already in the version projection.

## Questions and gaps

This is a starter, not a dedicated navigation-free mode or automatically
bound campaign. Public URLs and sitemap policy are unchanged. Initial
meta HTML uses the existing SSR renderer when enabled; after the browser
loads it also sees the description without SSR. No analytics, campaign
attribution, embedded lead form or conversion claims were introduced.

### Independent review correction

The Builder presents the lowest route ID for each normalized EN/FR language.
Its eager read now specifies that same ascending ID order. Description writes
lock the page's existing route rows in ID order and change the selected route
only; a sibling English regional route retains its distinct metadata. Existing
localized section/title write behavior is unchanged. The new regression first
reproduced en-US being overwritten by an en-GB edit, then verified both
editing and clearing en-GB preserve the en-US draft and published metadata
and the independent Arabic description.
