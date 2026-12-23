# Elcomware public-only Astro release

The owner approved replacing the temporary notice at elcomware.com on 23 December 2026. This is the **marketing website only**, not a Laravel Workspace activation.

The original prototype remains in `docs/prototype-v11/prototype`. The release
builder copies it outside the docs tree, applies the curated patch, builds Astro
directly without the original seed-generating build script, and checks the
public path set. It retains the responsive bilingual home design, service pages,
about, contact mailto, and privacy notice. It intentionally excludes the
prototype office, test forms/API, sample prices and vacancies, unverified work
and downloads. It preserves the source lockfile.

## Build

Use Node 24, npm, Python 3 and patch. The tested versions were Node 24.24.0 and
Astro 7.5.2. The exact optimized video and share cards are versioned release assets. From the repository root:

```sh
python3 deploy/public-astro/build.py /tmp/elcomware-public-release
node --check deploy/public-astro/worker.mjs
```

The builder produces `dist/` and `asset-manifest.json`. Compare the generated
manifest to the reviewed deployed asset manifest; build tool revisions can change bytes, so never reuse a stale manifest. Review new output
and screenshots before publishing. No Cloudflare credentials are in this repo.

## Actual deployment

Existing Worker `elcomware-holding-page` with apex and www custom domains.
Assets were attached using Cloudflare Workers Static Assets direct upload, as a
new version using this Worker module and an ASSETS binding:
`html_handling: auto-trailing-slash`, `not_found_handling: 404-page`,
`run_worker_first: true`. The previous notice was left active during upload.

- Active public marketing version `aaa56662-0c90-46b5-acaf-7b91bc0ae9d2`.
- Deployment `93dae280-ba20-46e5-aa41-46b896358d7a`, 100% confirmed.
- Previous notice version `28fdb413-3779-4e50-96be-856e01163b47` retained as a rollback option.
- Zone remained Free Website; the three MX records were unchanged.
- 62 public paths / 61 unique assets. The nine-second video was optimized at
  its original 1440×810 size (FFmpeg 7.1.6: H.264, CRF 24, 950k max rate,
  1900k buffer, faststart); the social cards are 1200×627 JPGs.

The 16 indexable pages are listed in the sitemap. Root is the canonical English
homepage; `/en/` redirects to root. HTTPS/www redirects and proper missing-route
404s are preserved. Non-GET/HEAD methods return 405. Live checks and actual
browser navigation (EN/FR, theme switch, hero slide and service detail) passed.
The previous preview build also passed 32 local desktop/mobile page visits.

The private app, authenticated staging, journal, tools and portfolio are separate
release gates. No provider subscription, customer account, actual email send,
database or OCI workload was changed.

The deployed raw routing module SHA-256 is
`c97c07cf923a39ab4683c8e2381f75087c25bf95cced0d4129428914471e73aa`.
The tracked `worker.mjs` is formatting-only equivalent.

Actual clean temporary-copy rebuild using the committed optimized asset:
`18 HTML pages, 62 assets`; generated asset manifest **62/62 identical** to
the deployed manifest. This verifies the published payload, not merely a
similar screenshot.
