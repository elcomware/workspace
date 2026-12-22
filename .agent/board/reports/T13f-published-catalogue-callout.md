## What I did

- Added an optional Catalogue link to the existing Call to action section on custom pages of the configured main public site. Only active published offers from the same tenant are selectable and accepted by create/save actions; the block stores only the offer code, not a second arbitrary URL.
- The public button uses the existing localized project brief, with the offered service and current published offer preselected. When the offer is withdrawn, the button is suppressed in both the public page and the editor canvas; demo data cannot supply a replacement. No price, tracking, proof or new public form was added.
- Existing ordinary links and authored headings remain unchanged. The editor canvas and public page use the same English/French default label for an available offer. The optional field aligns with the editor's existing snapshot ordering so a saved draft becomes clean.

## Checks

| Check                                        | Command                                      | Real final output                                                                                                                                                                                                                                                                                                                                                          |
| -------------------------------------------- | -------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Publishing and published-builder regressions | Isolated PostgreSQL Pest                     | `{"tool":"pest","result":"passed","tests":7,"passed":7,"assertions":209,"duration_ms":4326}`                                                                                                                                                                                                                                                                               |
| PHP static analysis                          | Scoped PHPStan on six backend files          | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                                                                                                                                                                                                          |
| Frontend style                               | Scoped VP on editor and public rendering     | `pass: Found no warnings or lint errors in 5 files`                                                                                                                                                                                                                                                                                                                        |
| Actual Chromium                              | Real isolated synthetic tenant and Catalogue | `PASS actual tenant editor showed the EN/French canvas default for a live Catalogue reference; draft and synthetic publish sent only offer code; EN/FR public CTA prefilled exact published offer and service without submission; withdrawing all live offers suppressed editor/public CTA even when bundled prototype had same code; 390px without overflow/page errors.` |

## Screenshots

Reviewed the actual French Page Builder and public phone callout, existing brief prefill and withdrawn public result in `workspace-resume-evidence/public-offer-cta-verify/`. Viewed the final editor proof with the French default label and live selected offer, plus the final public page, populated brief and withdrawn result on phone.

## Self-review against the guide

Only the configured public site's custom builder pages use this CTA. This slice does not add a new page kind, a campaign factory, third-party tracking, a proof library, or a different lead form.

## Data

No migration, real lead submission, outward email, production publishing or deployment. Every write used fictional data in a disposable local PostgreSQL application.

## Speed

The editor gets one bounded Catalogue provider result for the public site. Save validates all offer codes against one list only if a section uses one. Public rendering reuses the existing live Inertia feed with no new request, dependency, visitor identifier or stored price.

## Questions and gaps

Withdrawn stored links remain in drafts for editors to clear or replace. Elsewhere in the site, legacy prototype fallback behavior is unchanged; this CTA deliberately never reads it.
