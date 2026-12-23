# M2 — client and workspace branding clarity

## What I did

Actual browser review found a tiny unreadable horizontal wordmark in the square sidebar image and context-dependent French labels. The shared workspace shell now uses the existing approved 192-pixel application icon as its fallback while preserving a configured public brand slot. Client news translates the neutral system actor, and support status uses the localized status label rather than an action verb. No additional asset is needed.

## Checks

Exact corrected source `610b9b80650c3c972e7379afd9a614be7da1d13d` [hosted CI 51343296317](https://github.com/elcomware/workspace/actions/runs/51343296317): `completed / success`.

| Check                                         | Command                              | Real final output                                                                |
| --------------------------------------------- | ------------------------------------ | -------------------------------------------------------------------------------- |
| Integrated translation                        | Pest TranslationKeysTest             | `4 tests, 95 assertions, passed`                                                 |
| Types                                         | tsc --noEmit                         | exit 0                                                                           |
| Formatting                                    | targeted VP and Pint                 | passed                                                                           |
| Actual corrected browser and SSR              | isolated EN light / FR dark          | 16 checks passed, existing fallback natural 192x192                              |
| Actual configured slot                        | fresh seeded external client browser | HTTP 200, correct same-origin public slot natural 128x128                        |
| Fresh PG migration and seeds + repeat migrate | isolated PostgreSQL                  | success                                                                          |
| Media doctor's actual output                  | artisan media:doctor                 | `Media storage is healthy.` Static duplicates, unassigned slots, public leaks: 0 |
| Hosted full checks                            | exact source CI above                | success                                                                          |

The first source run failed the fresh-install Media doctor because adding a separate static asset duplicated a library item. The correction uses the already-existing icon; no Media audit changes or exceptions.

## Screenshots

Private actual portal fallback before/after and configured-slot browser evidence was manually inspected. EN light and FR dark screen rendering, legible mark, decorative alt, accessible link label and correct French actor/status were checked. 1180 and all staff shell variants were not individually rerun for this small shared-shell correction.

## Self-review against the guide

Reuses existing brand asset and slot priority. No new colour, spacing or UI control. Existing translation keys reused.

## Data

No business data, migration, seed, grant, posting or project changes. Fresh fixture seed and Media health check only; no real system affected.

## Speed

No added per-page query, index, cache or queue. Existing shared public slot lookup retained.

## Questions and gaps

This is visual correctness and fresh-install acceptance for the scoped change, not deployment or whole-client acceptance.
