# L04 · Public content review and first import manifest

The reviewed temporary one-page source is a candidate for a full Laravel release, not an approval to publish all Laravel routes. This manifest is a deterministic **review-only** artifact; it performs no database or media writes. The draft import command is separate from explicit publication review. The existing live one-page site remains in place.

Candidate home copy in both languages and 8 source-asset hashes are in `manifest.json`. The company mailbox, LinkedIn and Lomé location come from the already approved temporary public page. No temporary coming-soon or no-accounts/no-forms privacy wording is taken into the full site. Concept imagery must be reviewed as illustration, not claimed work; placement and rights are marked pending. Approve the full app's actual text, offers, claims, form/privacy policy and media rights before publication.

Reproduce from the repository checkout:

```sh
python3 deploy/production/content-review/build-review-manifest.py --check deploy/production/content-review/manifest.json
```

## One public page review list

The canonical English home is `/en/` and the French home is `/fr/`; the apex remains compatible with earlier browser-cached redirects. The locale decision updates the manifest fingerprint before any real intake. Both languages need full-site approval; all 60 fixed URLs are listed below. All dynamic catalogue offers and custom pages must be added to this inventory with exact prices/quote labels and canonical slugs before publication.

| Page                 | English                     | French                      | Basis                                                            |
| -------------------- | --------------------------- | --------------------------- | ---------------------------------------------------------------- |
| home                 | `/en/`                      | `/fr/`                      | interim-copy-candidate                                           |
| about                | `/en/about/`                | `/fr/about/`                | full-site editorial/tool review required                         |
| services             | `/en/services/`             | `/fr/services/`             | interim-service-summary-candidate; full detail pending           |
| services/identity    | `/en/services/identity/`    | `/fr/services/identity/`    | interim-service-summary-candidate; full detail pending           |
| services/technology  | `/en/services/technology/`  | `/fr/services/technology/`  | interim-service-summary-candidate; full detail pending           |
| services/environment | `/en/services/environment/` | `/fr/services/environment/` | interim-service-summary-candidate; full detail pending           |
| contact              | `/en/contact/`              | `/fr/contact/`              | interim-contact-details-candidate; full form and privacy pending |
| privacy              | `/en/privacy/`              | `/fr/privacy/`              | full application privacy wording required                        |
| work                 | `/en/work/`                 | `/fr/work/`                 | project evidence and image rights required; no fictional claims  |
| work/school          | `/en/work/school/`          | `/fr/work/school/`          | project evidence and image rights required; no fictional claims  |
| work/library         | `/en/work/library/`         | `/fr/work/library/`         | project evidence and image rights required; no fictional claims  |
| work/ngo             | `/en/work/ngo/`             | `/fr/work/ngo/`             | project evidence and image rights required; no fictional claims  |
| work/reception       | `/en/work/reception/`       | `/fr/work/reception/`       | project evidence and image rights required; no fictional claims  |
| insights             | `/en/insights/`             | `/fr/insights/`             | full-site editorial/tool review required                         |
| insights/brand-guide | `/en/insights/brand-guide/` | `/fr/insights/brand-guide/` | full-site editorial/tool review required                         |
| insights/handoffs    | `/en/insights/handoffs/`    | `/fr/insights/handoffs/`    | full-site editorial/tool review required                         |
| insights/shared-desk | `/en/insights/shared-desk/` | `/fr/insights/shared-desk/` | full-site editorial/tool review required                         |
| products             | `/en/products/`             | `/fr/products/`             | full-site editorial/tool review required                         |
| sectors              | `/en/sectors/`              | `/fr/sectors/`              | full-site editorial/tool review required                         |
| concepts             | `/en/concepts/`             | `/fr/concepts/`             | full-site editorial/tool review required                         |
| concepts/studio      | `/en/concepts/studio/`      | `/fr/concepts/studio/`      | full-site editorial/tool review required                         |
| concepts/work        | `/en/concepts/work/`        | `/fr/concepts/work/`        | full-site editorial/tool review required                         |
| concepts/institution | `/en/concepts/institution/` | `/fr/concepts/institution/` | full-site editorial/tool review required                         |
| pricing              | `/en/pricing/`              | `/fr/pricing/`              | rates and offers require explicit owner approval                 |
| resources            | `/en/resources/`            | `/fr/resources/`            | full-site editorial/tool review required                         |
| discover             | `/en/discover/`             | `/fr/discover/`             | full-site editorial/tool review required                         |
| develop              | `/en/develop/`              | `/fr/develop/`              | full-site editorial/tool review required                         |
| deploy               | `/en/deploy/`               | `/fr/deploy/`               | full-site editorial/tool review required                         |
| letterhead           | `/en/letterhead/`           | `/fr/letterhead/`           | full-site editorial/tool review required                         |
| careers              | `/en/careers/`              | `/fr/careers/`              | full-site editorial/tool review required                         |

## First safe editorial draft import

First provision the verified founding owner and organisation. Preview `php artisan workspace:prepare-public-site <editor-membership-id>`. On an explicitly approved empty target, run it with `--apply-setup --confirm` to prepare the primary website, enabled EN/FR locales and normal media libraries. Use the printed website ID. An existing partial setup must be reviewed manually; the command does not overwrite it. This operator command previews four bilingual editorial records without writing. The explicit draft application requires the exact canonical manifest hash and a current authorized publishing editor; it creates eight unpublished route drafts, including the six authored home sections in each home revision, not demo organizations, users, clients, accounting history or offer values. Production draft writes additionally require an explicit confirmation and must wait for the owner-approved environment. Never publish as part of this command.

```sh
php artisan workspace:import-public-review-drafts <editor-membership-id> <primary-site-id>
```

After approval, the operator can add `--apply-drafts --manifest-sha=<reviewed-canonical-sha256>` and the production confirmation when appropriate. Re-running the same manifest creates no new draft or audit record. An existing partial/changed/published site is refused for manual review rather than overwritten. The import uses the existing draft revision and Access contracts and deliberately does not ingest or publish media until the separately reviewed asset phase.

Only the exact approved draft versions/media should be published in a distinct owner-approved release step. Validate the homepage and all public source routes against actual approved copy, public metadata and assets, no demo seeders, no provider calls in local tests, no production deployment or DNS change during this preparation.
