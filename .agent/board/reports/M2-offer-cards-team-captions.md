# M2 — Compact catalogue cards and distinct Team captions

## Change

Only offer index artwork is affected: a card with no assigned cover, or a failed cover, no longer renders a blank image frame. Real managed media remains in the existing cover treatment, and content/keyboard behavior are preserved. The card uses its natural height. Full price labels take their own gallery row so long currency values and translated status labels do not split digits. Team task titles and their project captions have separate lines. No changes to authored titles, prices, statuses, data or publications.

## Verification

- Actual isolated PostgreSQL red fixture in EN/light/1440 and FR/dark/390: old absent and deliberately failed cover both occupied blank frames; caption was inline. A positively assigned synthetic managed image served actual HTTP 200, then only that local image was intercepted as 404. All media assignment was through the application's authorized services in the disposable fixture.
- Actual green in both profiles: absent and failed covers omitted, valid image retains 2.12 aspect, keyboard opens the intended offer, list/gallery toggle works, Team title/caption separated by measured 2 px. Screenshots inspected. A final gallery review found price digits could wrap beside the localized status; after layout correction 11/11 price labels per locale (22 total) have one text line and remain within card bounds. Existing amounts preserved.
- Scoped formatting, build/SSR and TypeScript passed; final CSS-only polish followed by another successful build and actual browser. [Exact hosted source CI](https://github.com/elcomware/workspace/actions/runs/51336941855) for `09781929d3653e8e41c5b4338ed0b0704ef70c49` completed successfully.

## Limits

Managed image fixture is intentionally synthetic, not a new official artwork asset. Website content authoring, public marketing images and payment amounts are not changed. No external requests, real application writes or provider use; all proof in disposable database/browser. This is a scoped visual correction, not final all-route acceptance.
