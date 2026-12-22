# M4 · Stop resending the complete translation dictionary on every navigation

## Scope

The first PostgreSQL baseline identified 162,808 bytes of English and 188,617 bytes of French translation data in initial Inertia responses. Translations are static public copy, not tenant data. Use Inertia's once-prop protocol with a locale and exact dictionary-content key. A changed locale or dictionary revision must return fresh translations, and a full initial visit still receives them.

## Verification

- Red: new feature test failed before implementation because the initial response had no translation once-prop metadata.
- Green: the test passed 12 assertions: initial English content, omission for the loaded key on a different route, French reload with a different key, and revised French file forcing a new dictionary.
- Whole SQLite suite: 529 tests, 511 passed, 18 expected skips, 10,062 assertions (96.463 s).
- PHPStan rerun: zero errors; Pint passed. Initial PHPStan detected a hash failure type; explicit missing-file/hash-failure handling fixed it.
- Actual browser in the disposable PostgreSQL workspace: sign in, Dashboard → Scorecard link → Strategy; matching Inertia request advertised its loaded translation key, response omitted the dictionary and the rendered route settled. Switch to French and back to English through the account menu: verified visible translated heading and restored English. Browser back and forward restored the expected routes; a fresh Strategy deep link rendered; a separate 390px client sign-in and subsequent project navigation also omitted the loaded dictionary. Captured desktop evidence; not a full visual acceptance of Strategy or the portal.

## Matched response sizes

Isolated PostgreSQL seeded test data, read-only Laravel kernel requests, same exact candidate and route; compare full response with no loaded key to a response advertising the current translation key. Uncompressed response-body bytes, no benchmark of network or production latency.

| Route     | Locale | Fresh bytes | Loaded bytes | SQL queries (both) |
| --------- | ------ | ----------: | -----------: | -----------------: |
| Dashboard | EN     |      201728 |        38904 |                 53 |
| Dashboard | FR     |      227537 |        38904 |                 53 |
| Strategy  | EN     |      342813 |       179989 |                 52 |
| Strategy  | FR     |      368622 |       179989 |                 52 |
| Sales     | EN     |      203791 |        40967 |                 48 |
| Sales     | FR     |      229600 |        40967 |                 48 |

The English dictionary is not resent (162,808 bytes), nor the French dictionary (188,617 bytes). The metadata itself adds a small overhead to fresh responses. No reduction in SQL queries is claimed; query-count, concurrent load, Redis and other payload improvements remain separate. Freshcheck forces isolated array cache. The actual browser Strategy navigation produced approximately 178 KB of decoded JSON rather than the previous roughly 343 KB full payload.

## Next

The French view revealed untranslated Strategy contextual navigation, status badges and generated descriptions despite the language switch working. Treat these as targeted M2 acceptance defects without translating user-authored names. Investigate common navigation query counts, Finance GET initialization locks, and media/people payloads separately. No financial posting code or provider transmissions were changed.
