# Public locale homes

Owner decision of 23 December 2026: the new Laravel public site follows the same language-prefix convention for both languages.

- English home: `/en/` (the `/en` alias also works).
- French home: `/fr/` (the `/fr` alias also works).
- The former Astro apex `/` is a permanent redirect to `/en/` preserving the query string.
- Both language menus, homepage links, page-builder visit/preview links and localized authored links use their language prefix. Canonical, hreflang, x-default and sitemap reflect the two canonical home addresses. Legacy editor previews remain renderable and noindexed.

This supersedes the earlier Laravel English-apex canonical decision only. The 15 other historical Astro URLs are retained and staging remains private/noindexed. This does not change the currently published one-page site or authorize the final switch.
