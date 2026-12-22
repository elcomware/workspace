## What I did

- Public Catalogue aliases reserve their normalized spelling across all offers in a tenant, whether published, draft, active or inactive. If historical records share an alias, neither is served publicly. Archiving or reopening either record does not let the other take over.
- Both normal create paths use the same tenant-row lock and collision check. Explicit conflicting codes fail validation; generated codes take the next available suffix. Existing codes and records are not renamed or deleted.
- Brief intake binds to the exact published Catalogue identity from the same live provider. Browser URLs and JSON still expose only the public string code, not the internal numeric record ID. Duplicate or unidentified adapter entries fail closed.

## Checks

| Check                                                                          | Command                                                                                    | Actual result                                                                                                                                                                                                         |
| ------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Legacy insertion orders, lifecycle, tenant isolation and exact intake identity | Isolated PostgreSQL Pest for Catalogue alias, Sales public attribution, Publishing builder | `{"tool":"pest","result":"passed","tests":9,"passed":9,"assertions":282,"duration_ms":4390}`                                                                                                                          |
| Static analysis                                                                | Scoped PHPStan                                                                             | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                                                     |
| PHP formatting                                                                 | Scoped Pint                                                                                | Passed                                                                                                                                                                                                                |
| Diff                                                                           | `git diff --check`                                                                         | No output, exit 0                                                                                                                                                                                                     |
| Exact browser                                                                  | Isolated old link → legacy collision → archive/reopen                                      | Passed: EN/FR Contact prefilled the original offer; a hidden legacy alias removed it from builder canvas, the public page and Contact. Archive/reopen and changing the active/published record never rebound the CTA. |

| Concurrent allocation | Two overlapping PostgreSQL application transactions in both winner orders | Passed: generated chose a suffix or explicit rejected; no normalized duplicate persisted. |

## Screenshots

- `alias-contact-unavailable-fr-390.png`: French Contact refuses a formerly live offer after quarantine.
- `alias-editor-unavailable-fr-1440.png`: French builder marks the stored offer unavailable and removes the canvas CTA.

## Self-review against the guide

No visitor controls, stored codes, offers, prices, publishing permissions or acquisition settings were changed. Public consumers do not guess an ambiguous offer. Existing builder withdrawal/unavailable UI handles quarantined aliases.

## Data

No migrations. No deletion, rename, real lead submission, owner database access or public publishing. Both collision orders and version transitions were exercised with fictional records only.

## Speed

The live provider still uses one SQL query over its tenant Catalogue, with a grouped subquery that filters aliases uniquely before publication selection. Intake drops the redundant active-offer listing query and consumes the resolved record from that published result. The tenant-row lock is used only on new code allocation.

## Questions and gaps

Existing colliding records are intentionally still editable internally and absent from public results until an explicit data remediation decision. There is no supported code-renaming/deletion route; direct storage changes outside the application are not a supported lifecycle.
