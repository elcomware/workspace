# M5 · Immutable asset compression

## What I did

The staging nginx template now negotiates gzip for immutable CSS and JavaScript of at least 1 KiB in `/build/assets/`, with level 5, Vary and unchanged one-year expiry. The runbook records the identity/encoded-byte check. Dynamic PHP and media are not compressed by this origin rule.

## Checks

- Actual disposable TLS nginx lab: the prior template returned uncompressed static CSS/JS and the red assertion failed with `static CSS not compressed`. The corrected template passed syntax, HTTPS, expected MIME, encoding, Vary, expiry and decoded-byte equality. Outside static file was not compressed; no PHP or external provider requests.
- Exact source `7745d4b44a98edce84dc71111d70f9b8ce6b8892`: [hosted CI 51361434330](https://github.com/elcomware/workspace/actions/runs/51361434330), job `ci` completed with conclusion `success`. Local Markdown formatting passed; lint-only Markdown invocation had no lintable files. Clean hosted full checks passed.

## Screenshots

Not applicable to a server configuration change. Verified response headers and actual body bytes.

## Self-review against the guide

Only the staging template and runbook changed, no application, role, database, cache policy for dynamic requests or production environment changes.

## Data

No migrations, seeders, real host requests or customer data. Lab used current locally built static files copied into a private temporary HTTPS fixture.

## Speed

Actual origin response bytes for static CSS dependency sets from the current Vite manifest:

| Route                | Identity | Negotiated gzip |
| -------------------- | -------: | --------------: |
| Delivery             |   387459 |           75266 |
| Finance              |   381850 |           74510 |
| My Work              |   374387 |           72345 |
| Sales                |   384670 |           73925 |
| App JS (main module) |    84519 |           25185 |

The verified decoded bytes are identical. This is a measured static asset transfer improvement, not a full cold-browser route budget or host CPU and memory measurement.

## Questions and gaps

Repeat the browser route budget and host CPU measurements in the exact final environment. The owner has paused external staging and Claude will prepare OCI; no hosting activation or readiness claim.
