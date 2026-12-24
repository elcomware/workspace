# R2c · Public resource and sample interface translations

## Delivered

- Removed the local bilingual `t(en, fr)` functions in the resource library, tool showcase and
  library sample components. Their 28 English/French pairs now come from the shared `useT`
  helper and matching public-resources domain files. Existing text is preserved, not rewritten.
- The route-owned public catalogue now contains 39 keys; staff translations remain separate.
  Public route URLs, CMS-authored content, data models and forms are unchanged.

## Verification

- Red: public resource title absent from the French catalogue. Green: the public transfer suite
  verifies both routes, the once-prop cache identity and all 28 literal keys.
- 12 focused tests / 203 assertions passed; catalogue check, full frontend format/lint,
  TypeScript, client and SSR builds, and scoped Pint passed.
- Actual Chromium with local PHP and supervised SSR: English/French resource titles and tool
  headings present in SSR and visible after navigation, mobile width 390 without horizontal
  overflow, language switch and Back preserve the correct copy; zero page errors.
  Library sample bilingual labels exist in SSR and the mounted DOM (the decorative sample
  is CSS-hidden on the tested detail page, as before). Public dictionary JSON is 2,079 bytes
  in English and 2,279 bytes in French. These are raw dictionary measurements, not latency.
- Screenshots visually inspected at English desktop and French mobile. Synthetic content
  does not contain the approved site image; the resulting broken decorative image is noted for
  the separate editorial/media audit, not evidence of production readiness.

## Remaining

Continue translating remaining public inline strings by component, preserving authored site
content and distinguishing genuinely different meanings when a shared key has conflicting French.
No migrations, lockfiles, workflows, live content or deployment changes.
