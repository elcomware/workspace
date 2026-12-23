# Interim Elcomware one-page marketing site

A static, dependency-free English and French temporary website; no application,
database, analytics, account, form, or external runtime dependency.
The full Laravel application and previously published Astro site remain separate.

Build from a checkout:

```sh
python3 deploy/coming-soon/build.py /tmp/elcomware-holding-new
node --test deploy/coming-soon/worker.test.mjs
```

The builder uses the established prototype logo, hero and licensed fonts; the
optimised service images and social cards are stored in this directory. Its
manifest contains content hashes and sizes for Cloudflare Workers Static Assets.
Serve `dist` locally to inspect both languages. The Worker uses an ASSETS binding
with auto-trailing-slash HTML handling, 404-page not-found handling, and
run_worker_first enabled. Existing public marketing detail URLs temporarily
redirect to their corresponding sections. Unrelated paths return 404;
no application route is proxied.

## Verification (2026-12-23)

- Chromium English and French at 1440, 1180, 390 and 320 CSS pixels: 8/8
  with all images loaded, no horizontal overflow, one H1, 3 service cards,
  3 approach steps, functional section and language navigation, and no page errors.
- Final desktop and mobile screenshots visually reviewed.
- Node route checks: legacy paths in both languages, canonical redirects,
  method handling, 404 and headers.
- Built output: 18 public files totalling 581,729 bytes.
- Cloudflare version 4 was activated on 2026-12-23 after explicit owner approval. Public verification: 14 of 14 checks passed. The previous version
  is retained for rollback, but no longer served. Both languages return HTTPS 200; previous service routes redirect to their matching sections, unknown routes return 404.
  Do not change DNS or the Laravel hosting environment.
