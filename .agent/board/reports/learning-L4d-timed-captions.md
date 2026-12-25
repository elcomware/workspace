# L4d — Real multilingual timed captions (references 05 and 11)

## Delivered

Authors may attach multiple actual language tracks to a private native video, using a scalable content-language selector and editable WebVTT. Tracks are bounded and normalized to a plain timed-text subset (optional numeric cue IDs; no embedded style, HTML or arbitrary cue settings), with duplicate languages, invalid intervals, non-video resources and oversized content rejected. Review and publication freeze captions with the exact media resource and lesson. The learner receives only authorized track URLs; the browser's real caption control loads plain WebVTT from the current active grant, not an open storage URL. Existing releases retain their prior track list.

## Verification

Local full Pest: 1,024 passed, 126 skipped, 23,292 assertions. PostgreSQL: 38 passed, 1,853 assertions, no missing FK indexes. Focused native media tests: 5/133 (caption validation/normalization, denied inappropriate resource, authorization and stream checks). TypeScript, PHPStan, Pint, formatting/lint and client/SSR builds passed. Actual staff browser created English and French tracks in the native editor, saved the draft and reloaded both values. A new reviewed synthetic release rendered two real HTML video tracks and actual active English/French WebVTT cues during playback; the older frozen release still has none. Twelve language/theme/width views had no horizontal overflow or page errors. Private evidence includes actual author and learner screenshots.

## Boundaries

Native WebVTT subtitles are available for private local videos; audio retains accessible transcript text. No generated or inferred captions, no external streaming fetch, no live deployment or real learner data.
