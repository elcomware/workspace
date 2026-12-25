# C4b4 · Current authenticated file-delivery authority

## What I did

- Portal binds the neutral private delivery witness to an existing immutable file grant. It requires current authenticated buyer and consumed intent, exact tenant/order/line/generation, exact reviewed accepted v2 window, current full settlement/evidence, separate C5 known-zero hold state, current local restriction history, and exact currently eligible private release metadata.
- A read never issues/revives a grant. Missing/changed/partial/held/revoked/expired/withdrawn or wrong buyer yields null. Historical v1 accepted data remains readable by canonical history, not access.
- The selected witness uses the neutral database-only metadata lookup; no file existence, size, hash, path or network call while locked. Media owns separate exact same-byte preparation and rechecks authority. No route or output introduced.

## Checks

| Check             | Real result                                                                                                                          |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Test-first        | Positive witness initially null under default unavailable binding; expected failure.                                                 |
| SQLite            | 13 passed, 177 assertions after adding actual historical approved policy scope mismatch regression.                                  |
| PostgreSQL17.12   | Isolated UTF8 elcomware_freshcheck on actual merged prerequisite 7081a4f: 13 passed, 179 assertions; missing foreign-key indexes: 0. |
| PHPStan           | Scoped current delivery service, entitlement authority and provider: 0 errors.                                                       |
| Module boundaries | xmod: 0 refs.                                                                                                                        |
| Pint              | Changed service, provider and test/fixture formatted.                                                                                |
| Whole CI          | Exact merged prerequisite 7081a4f, hosted gate pending.                                                                              |

Actual synthetic canonical accepted grant and explicit synthetic full-settlement authority, no live payment. Assertions: read cannot create grant; exact current authenticated buyer witness, wrong buyer, missing/changed full proof, unknown C5, independently held/released access, expiry, withdrawal all tested. The actual DB-only release lookup is forwarded through a mock that explicitly forbids file checking and byte verification. Synthetic finite-window cases use explicitly approved finite policy, not mismatched mocked terms.

## Screenshots

None. Internal authority change only.

## Self-review against the guide

Neutral in-process witness only, nonserializable, current buyer guard, canonical grant and source read, no sensitive payload or token exposed. The application-level read path does not hash, stream, prepare, regenerate or issue. A retained grant record is not a delivery permission.

## Data

No migration, seeders, owner data or production change. Test fixtures only explicitly grant synthetic authority; actual digital settlement authority remains unavailable until the separate verified capture/manual digital implementation.

## Speed

Bounded exact buyer/grant first scope read, consistent organization/source locks and exact grant re-read, bounded local history. Database-only release metadata, no object storage or hash within selected transaction. The same historical policy lookup additionally matches exact offer, seller, currency, terms version, amount and other frozen commercial fields; no added queries. No metadata-list expensive checks, cache or job.

## Questions and gaps

Current actual Finance digital verified-full evidence and Media same-byte delivery integration/route are separate prerequisites. No provider, actual live buyer grant, file delivery or launch. Whole exact hosted CI required.
