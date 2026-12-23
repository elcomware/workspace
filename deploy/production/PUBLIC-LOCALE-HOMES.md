# Public locale homes

Owner decision of 23 December 2026: the new Laravel public site follows the same language-prefix convention for both languages.

- English home: `/en/` (the `/en` alias also works).
- French home: `/fr/` (the `/fr` alias also works).
- The apex `/` chooses a supported saved member language when signed in, otherwise the browser language preference (English fallback). It redirects French preferences to `/fr/` immediately. For English, it initially renders English with `/en/` canonical. The interim Worker historically returned permanent redirects in the opposite direction; a returning browser might otherwise enter a redirect loop, including after rollback. The opt-in `WORKSPACE_PUBLIC_APEX_REDIRECT` enables the non-cacheable temporary redirect for English as well, preserving query strings, only after the operator verifies cutover and rollback compatibility. All negotiated apex responses are private and non-cacheable. Keep it off for initial cutover.
- Both language menus, homepage links, page-builder visit/preview links and localized authored links use their language prefix. Canonical, hreflang, x-default and sitemap reflect the two canonical home addresses. Legacy editor previews remain renderable and noindexed.

This supersedes the earlier Laravel English-apex canonical decision only. The 15 other historical Astro URLs are retained and staging remains private/noindexed. This does not change the currently published one-page site or authorize the final switch.
