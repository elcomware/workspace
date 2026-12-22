## What I did

- Put absolute canonical and verified EN/FR language hints in the initial public HTML for built-in marketing pages and published custom builder pages. The origin comes only from validated app configuration, not the request host. Aliases and transient user/query parameters do not become canonical URLs. The client no longer emits its old relative alternates.
- Published custom pages keep their real slug; an alternate is offered only if the other enabled locale is published for the same selected page. Invalid or missing builder routes return HTTP 404 with noindex. The existing builder iframe preview remains HTTP 200 plus noindex so it can receive a private draft from its parent; no server response exposes that draft.
- Added a static /sitemap.xml from the existing route map. It lists no workspace, portal, custom drafts, preview paths, aliases or query variants.

## Checks

| Check                                                 | Command                                                                                                                      | Real final output line                                                                                                                                                                        |
| ----------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Existing website, SEO and real Publishing regressions | Isolated PostgreSQL Pest: WebsiteSeoTest, WebsiteTest, PublicBuilderPageTest                                                 | `{"tool":"pest","result":"passed","tests":12,"passed":12,"assertions":480,"duration_ms":3766}`                                                                                                |
| Scoped PHP analysis                                   | `phpstan analyse --no-progress --memory-limit=2G` on SEO support, controller, DTO, PublishedWebsite implementation and route | `{"tool":"phpstan","result":"passed","errors":0}`                                                                                                                                             |
| PHP format                                            | `pint --test` on touched PHP and tests                                                                                       | `{"tool":"pint","result":"passed"}`                                                                                                                                                           |
| Client format and lint                                | `vp check resources/js/pages/site/components/SiteLayout.tsx`                                                                 | `pass: Found no warnings or lint errors in 1 file`                                                                                                                                            |
| SSR and client                                        | Exact combined build (14410), client/types+SSR                                                                               | `✓ built in 3.12s` (SSR terminal line; exit 0)                                                                                                                                                |
| Actual local HTTP, no SSR                             | Separate synthetic Laravel/PostgreSQL app                                                                                    | `PASS actual non-ssr HTTP initial HTML: trusted canonical/alternates, published builder slug pair, genuine draft/unknown 404, preview noindex, static sitemap (60 URLs), no duplicate hints.` |
| Actual local HTTP, real SSR                           | Same Laravel app plus fresh Inertia SSR renderer; asserted real contact form markup in initial HTML                          | `PASS actual ssr HTTP initial HTML: trusted canonical/alternates, published builder slug pair, genuine draft/unknown 404, preview noindex, static sitemap (60 URLs), no duplicate hints.`     |
| Diff                                                  | `git diff --check`                                                                                                           | No output, exit 0.                                                                                                                                                                            |

## Screenshots

This is initial-HTML and XML work rather than visual layout. Inspect saved response artifacts in `workspace-resume-evidence/public-seo-verify/` (both SSR modes, including sitemap XML and raw preview/missing/published markup). No visible controls changed.

## Self-review against the guide

Only active published locale variants of the same tenant and selected builder page emit alternates; a lone available language gets only its own canonical. Sitemap entries come from the dispatcher's actual site-path map. Existing content, languages, visitor routes and CMS permissions remain intact.

## Data

No migration, changes to the owner's data, deployment or public publishing. Isolated verification used fictional published and draft builder fixtures and array mail.

## Speed

Static SEO and sitemap add no database work. The existing custom page query includes one correlated existence check for enabled locale membership using its existing tenant, site and locale keys; no additional SQL round trips or page-body loads, no new index or cache.

## Questions and gaps

This slice does not put custom builder pages in the sitemap, generate schema or open-graph claims, add campaign landing factories, or alter price/proof data. Existing SSR image warnings from empty media slots in the minimal synthetic fixture did not affect head/status evidence.
