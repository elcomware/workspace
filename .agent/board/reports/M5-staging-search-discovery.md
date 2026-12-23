# M5 — staging discovery and access smoke

## What I did

Applied the secondary noindex header to the staging-only approved nginx vhost and repeated it in the storage location where its existing nosniff directive changes nginx header inheritance. The runbook now requires signed-out Access denial for public EN/FR, sitemap and downloads, signed-in noindex, and separate production canonical/hreflang/sitemap checks. No production config or Cloudflare account change.

## Checks

Exact source `b5021a13c0600a452cfb85e6862feee66e0025fc`, [hosted CI 51346175721](https://github.com/elcomware/workspace/actions/runs/51346175721): `completed / success`.

| Check               | Command                                | Real final output                                                                                                        |
| ------------------- | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Static inheritance  | guarded template inspection            | PASS staging server & storage noindex, nosniff retained, no unreviewed location override                                 |
| Actual nginx config | nginx -t on isolated rendered template | syntax is ok; test is successful                                                                                         |
| HTTPS header        | isolated self-signed loopback only     | PASS storage file200; missing404; built asset200; EN/FR and sitemap500 (intentionally absent FastCGI); denied dotfile403 |
| Hosted full CI      | exact source job above                 | success                                                                                                                  |

All seven observed responses had X-Robots-Tag noindex; storage responses retained nosniff. The no-upstream 500 responses verify error header inheritance, not Laravel application success. Actual Access, real staging origin and production cutover are not tested.

## Screenshots

No user interface change. Direct HTTPS response headers inspected in isolated nginx.

## Self-review against the guide

No change to application authorization, ETags, media ownership, cache eligibility or production routing. Noindex is not access control.

## Data

No database, migration, seeder, actual provider, traffic or real hostname changed.

## Speed

No extra per-request DB query, cache or worker. Adds a response header only.

## Questions and gaps

The actual approved private stage host must run the Access and header checks; production separately confirms no staging hostname/header leakage in canonical, hreflang or sitemap responses.
