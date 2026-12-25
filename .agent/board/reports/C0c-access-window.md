# C0c · Explicit reviewed digital access windows

## What I did

- Catalogue commercial approval requires an explicit reviewed access window. File delivery can be finite or explicitly non-expiring; premium access uses the exact approved duration and generated outputs require a finite window. All start at the verified-full settlement instant, not order creation or first login.
- Prepared and Sales accepted digital snapshots carry a v2 access pin. The historical v1 fingerprint and accepted read remain unchanged. Old unreviewed policies cannot start new purchase review or acceptance; no stored commercial evidence is rewritten.
- Added neutral historical Catalogue authority through the canonical approved policy and accepted line. It pins the reviewed facts even after later publication, and refuses historical v1, missing, mismatched or ambiguous facts. It is not settlement or payment authority.
- Staff form and review summary show the window using existing accessible compact controls and translated help. Buyer review displays finite duration or explicit no expiry and the verified settlement anchor before consent. No payment activation.

## Checks

| Check                  | Real result                                                                                                                                                                                               |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Test-first             | New generation policy missing window initially approved unexpectedly; regression failed as intended.                                                                                                      |
| Final focused          | Latest merged main c3e874ea, 47 passed, 582 assertions across Catalogue/Sales/Portal/guest/grant/fingerprint. Includes exact original v1 digest golden fixture and historical import-shaped v1 retention. |
| PostgreSQL 17.12       | Same exact targeted tests on isolated UTF8 elcomware_freshcheck: 47 passed, 584 assertions.                                                                                                               |
| Index audit            | One preexisting missing FK index commerce_guest_challenges.registered_user_id; owning lane already preparing additive fix, no C0c workaround.                                                             |
| Buyer review HTTP      | 5 passed, 127 assertions, visible v2 window DTO and no digest/release leakage.                                                                                                                            |
| Broad earlier          | Catalogue/intent/guest/accepted order/grants/fingerprint 35 passed, 356 assertions.                                                                                                                       |
| Typecheck              | npm run types:check exited 0.                                                                                                                                                                             |
| Frontend build         | built in 4.27s with existing exact locked dependencies. Existing font paths resolve at runtime.                                                                                                           |
| Whole formatting/lint  | npm run check: all 1352 formatted; 560 lint without warnings/errors.                                                                                                                                      |
| Static                 | Scoped PHPStan passed 0 errors; initial full worker killed SIGKILL by shared memory pressure, full hosted gate required.                                                                                  |
| Module isolation       | xmod: 0 refs.                                                                                                                                                                                             |
| Translation generation | 6192 keys each; consistent.                                                                                                                                                                               |
| Owner data             | Not run against owner database; synthetic fixtures only.                                                                                                                                                  |

## Screenshots

Actual Laravel/Chromium EN desktop (1440) and FR dark phone (390), staff window form and buyer review. Both zero viewport overflow/page errors. In isolated synthetic staff data, saved and approved a 30-day file duration from legacy review-required; buyer review displayed separate explicit non-expiring file policy and after verified payment. No charge, order acceptance or grant written in browser. Four final screenshots preserved in review handoff.

## Self-review against the guide

Used actual shared Combobox, HelpTip, locale and token surfaces. Separate authored terms remain language-specific. Do not infer expiry from missing data. Existing v1 historical acceptance remains readable but unable to start new purchase or issue a grant without v2 authority. No publication hash or private delivery pin exposed in buyer response.

## Data

No schema changes: explicit reviewed policy version uses existing immutable terms JSONB and accepted digital delivery JSONB. Earlier accepted v1 retained. Synthetic fresh fixture tests and an isolated copied synthetic SQLite browser database; no owner data or deployment.

## Speed

No new index or cache. Existing exact policy and accepted line reads are bounded. No storage/network/payment operation while resolving terms. No new queue.

## Questions and gaps

Finance actual full settlement authority, provider preflight/capture and active access restrictions remain separate gates. No live payment, generator, download or launch. Exact final hosted CI required. Future activation must also require current eligible release/capability and reviewed v2; historical orders remain records, not a way to charge without new reviewed consent.
