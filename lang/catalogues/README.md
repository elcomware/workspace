# Translation catalogues

The language/domain JSON files here are the authoring source for sentence-keyed UI translations.
Laravel and the shared React translator use the generated `lang/en.json` and `lang/fr.json` files.
Native Laravel group translations (validation, authentication and pagination) remain in
`lang/{locale}/*.php`.

- Find the existing English key before adding one. Choose its owning feature domain, or a shared
  domain when several features genuinely use the same wording.
- Add or edit the key in the same domain in every supported language. Preserve named placeholders.
- `reference-review.json` retains existing dynamic or not-yet-attributed keys. Do not delete entries
  merely because a literal-source scan cannot find them.
- `public-navigation.json` contains the shared public navigation vocabulary, not CMS-authored content.
- Generate native dictionaries with `php scripts/agent/build-translation-catalogues.php --write`.
- Verify with `php scripts/agent/build-translation-catalogues.php --check`. The build rejects duplicate
  keys, missing domains or keys, inconsistent placeholders and stale generated dictionaries.

Adding a locale also requires explicit application support for routing, formatting, plural rules,
account preferences, public content and accessibility. Adding a folder alone does not enable it.
