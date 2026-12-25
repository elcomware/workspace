# L4b — Native private media and lesson player (reference 11)

## Delivered

The existing learner grant can play its exact reviewed, pinned private video and audio resources in the browser. Private Learning uploads accept browser-safe video/audio MIME types. The media contract streams verified local originals with a single byte range (including suffix/open ranges), exact content length, 206/416 and private no-store headers. Unrelated, suspended, non-playable or unclean assets are denied; attachment downloads remain separate. The current private local disk is supported; an independent remote-storage implementation is required before marketing external object-storage seeking.

The lesson canvas now uses a compact course header, actual completion progress and previous/next navigation, collapsible outline, content and learning outcomes, real video/audio controls, available transcript, assessment action and independent resource rail. The course title returns to its root. The result retains the shared chiseled system and mobile behavior.

## Verification

Full local Pest: 1,023 passed, 126 skipped, 23,216 assertions. PostgreSQL: 37 passed, 1,777 assertions, zero missing foreign-key indexes. Tests cover actual media upload, exact byte range/suffix/full content, malformed range, non-playable image, cross-user and suspended access, and authorization immediately before streaming. Formatting, lint, TypeScript, PHPStan, Pint and client/SSR builds passed. The browser actually decoded the original VP9 video and MP3 diagnostic fixture, played both, sought to 2.5 seconds, observed HTTP 206 and opened its transcript. Twelve EN/FR light/dark 1440/1180/mobile screenshots had no page errors or horizontal overflow.

## Boundaries

The video test pattern and single diagnostic tone are original technical fixtures, not customer training content. The reference includes a rich personal note editor and timed captions; those are separate follow-up work. There is no invented caption track, real certificate, live charge or deployment. Screenshots and side-by-side proof remain private.
