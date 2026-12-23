# Temporary Elcomware public holding page

This is a small bilingual public notice for elcomware.com while the Laravel
public website and private Workspace staging are being prepared. It is not the
Workspace application and contains no user accounts, documents or private data.
It links to the existing contact address and reuses the approved repository
brand logo, square mark, and fonts. No real enquiry is submitted by the page.

Build a deployable module using Python 3 from the repository root:

```sh
python3 deploy/holding/build.py /tmp/elcomware-holding.mjs
node --check /tmp/elcomware-holding.mjs
```

The deployed module is generated from the template and existing assets; no
additional duplicate static files are placed in the Laravel Media library.
The holding Worker has no bindings, external fetches, secrets or paid runtime
products. It serves only GET/HEAD, the English root and French /fr/ page, local
logo/icon/fonts, robots.txt and sitemap.xml. Unknown URLs return 404; HTTP and
www redirect to the canonical HTTPS origin.

## Actual activation

On 23 December 2026, the active Cloudflare Free Website zone had no apex/www
site records, and Universal SSL was active. Created the temporary Worker
`elcomware-holding-page` and attached elcomware.com and www.elcomware.com custom
domains without overriding an existing origin or altering the existing MX,
SPF/DKIM and email routing configuration. No paid subscription was enabled.
The final formatted-source deployment was verified separately; no credentials
or provider API tokens belong in this repository.

The existing staging and production cutover runbooks govern the real application.
Only after the full public origin has been approved and verified should the
holding Worker be deliberately replaced at the apex and www. Keep the public
address and mail DNS unchanged; do not point it at the private Workspace
staging origin. Verify normal HTTPS, language routes and redirects after any
cutover. Rollback and deletion are operator-controlled, not automatic.
