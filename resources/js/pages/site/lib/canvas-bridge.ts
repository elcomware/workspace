import type { Layout } from './page-blocks';

type WireEvent = { source: unknown; origin: string; data: unknown };
export type CanvasView = { selected: string | null; focus: boolean };
const record = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const shortText = (value: unknown, max: number): value is string =>
    typeof value === 'string' && value.length <= max;
const blockId = (value: unknown, ids: readonly string[]): value is string =>
    shortText(value, 64) && value.length > 0 && ids.includes(value);

/** Accept only the current explicitly identified same-origin parent/child. */
export function matchesPreviewSender(
    event: WireEvent,
    expectedSource: unknown,
    origin: string,
    token: string,
): boolean {
    return Boolean(
        expectedSource &&
        token &&
        token.length <= 128 &&
        event.origin === origin &&
        event.source === expectedSource &&
        record(event.data) &&
        event.data.layoutToken === token,
    );
}

export function parseCanvasView(
    raw: unknown,
    ids: readonly string[],
): CanvasView | null {
    if (
        !record(raw) ||
        typeof raw.focus !== 'boolean' ||
        (raw.selected !== null && !blockId(raw.selected, ids)) ||
        (raw.focus && raw.selected === null)
    )
        return null;
    return { selected: raw.selected as string | null, focus: raw.focus };
}

export function parseCanvasSelection(
    raw: unknown,
    ids: readonly string[],
): string | null {
    return record(raw) && blockId(raw.canvasSelect, ids)
        ? raw.canvasSelect
        : null;
}

function validCopy(raw: unknown) {
    return (
        record(raw) &&
        ['marker', 'title', 'action', 'alt'].every((key) =>
            shortText(raw[key], 250),
        ) &&
        shortText(raw.text, 8000)
    );
}

/** Drafts are transported in memory only; reject unrelated slugs, malformed
 * blocks and oversized envelopes before passing anything to a renderer. */
export function parsePreviewLayout(raw: unknown, slug: string): Layout | null {
    if (
        !record(raw) ||
        raw.slug !== slug ||
        !shortText(raw.id, 64) ||
        !record(raw.title) ||
        !shortText(raw.title.en, 125) ||
        !shortText(raw.title.fr, 125) ||
        !Array.isArray(raw.blocks) ||
        raw.blocks.length > 60
    )
        return null;
    const ids = new Set<string>();
    for (const block of raw.blocks) {
        if (
            !record(block) ||
            !shortText(block.id, 64) ||
            !block.id ||
            ids.has(block.id) ||
            !['built-in', 'text', 'feature', 'callout', 'download'].includes(
                String(block.kind),
            ) ||
            typeof block.visible !== 'boolean' ||
            !validCopy(block.en) ||
            !validCopy(block.fr) ||
            !shortText(block.image, 40) ||
            !shortText(block.icon, 40) ||
            !shortText(block.href, 1790) ||
            !['none', 'grid', 'lines', 'dots'].includes(
                String(block.pattern),
            ) ||
            !['paper', 'ink', 'soft', 'gold'].includes(String(block.tone)) ||
            typeof block.flipped !== 'boolean' ||
            (block.media !== undefined &&
                (!Array.isArray(block.media) ||
                    block.media.length > 12 ||
                    block.media.some(
                        (item) =>
                            !record(item) ||
                            !shortText(item.url, 2048) ||
                            !shortText(item.title, 255) ||
                            !Number.isSafeInteger(item.id),
                    )))
        )
            return null;
        ids.add(block.id);
    }
    return raw as Layout;
}
