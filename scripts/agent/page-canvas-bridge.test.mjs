import test from 'node:test';
import assert from 'node:assert/strict';
import {
    matchesPreviewSender,
    parseCanvasView,
    parseCanvasSelection,
    parsePreviewLayout,
} from '../../resources/js/pages/site/lib/canvas-bridge.ts';

const trusted = {};
const origin = 'https://workspace.invalid';
const token = 'a34f7b65-1e2d-44d7-910c-c560301c1fc2';
await test('a preview message requires the exact frame, same origin and nonempty matching token', () => {
    const message = { source: trusted, origin, data: { layoutToken: token } };
    assert.equal(matchesPreviewSender(message, trusted, origin, token), true);
    assert.equal(
        matchesPreviewSender(
            { ...message, source: {} },
            trusted,
            origin,
            token,
        ),
        false,
    );
    assert.equal(
        matchesPreviewSender(
            { ...message, origin: 'https://foreign.invalid' },
            trusted,
            origin,
            token,
        ),
        false,
    );
    assert.equal(matchesPreviewSender(message, trusted, origin, ''), false);
    assert.equal(
        matchesPreviewSender({ ...message, data: {} }, trusted, origin, token),
        false,
    );
});
await test('canvas focus and selection refer only to bounded actual block IDs', () => {
    const ids = ['a', 'b'];
    assert.deepEqual(parseCanvasView({ selected: 'b', focus: true }, ids), {
        selected: 'b',
        focus: true,
    });
    assert.equal(
        parseCanvasView({ selected: 'absent', focus: true }, ids),
        null,
    );
    assert.equal(parseCanvasView({ selected: 'a', focus: 'true' }, ids), null);
    assert.equal(
        parseCanvasView({ selected: 'x'.repeat(65), focus: false }, ids),
        null,
    );
    assert.equal(
        parseCanvasView({ selected: null, focus: false }, ids)?.selected,
        null,
    );
    assert.equal(parseCanvasSelection({ canvasSelect: 'a' }, ids), 'a');
    assert.equal(parseCanvasSelection({ canvasSelect: 'bad' }, ids), null);
});

await test('layout preview is bounded and tied to the exact page slug', () => {
    const copy = {
        marker: '',
        title: 'A heading',
        text: 'Body',
        action: '',
        alt: '',
    };
    const block = {
        id: 'b',
        kind: 'text',
        visible: true,
        en: copy,
        fr: copy,
        image: '',
        icon: '',
        href: '',
        pattern: 'none',
        tone: 'paper',
        flipped: false,
    };
    const draft = {
        id: 'page',
        slug: '/sample',
        title: { en: 'Sample', fr: 'Exemple' },
        blocks: [block],
    };
    assert.equal(parsePreviewLayout(draft, '/sample'), draft);
    assert.equal(parsePreviewLayout(draft, '/different'), null);
    assert.equal(
        parsePreviewLayout({ ...draft, blocks: [block, block] }, '/sample'),
        null,
    );
    assert.equal(
        parsePreviewLayout(
            {
                ...draft,
                blocks: [{ ...block, en: { ...copy, text: 'a'.repeat(8001) } }],
            },
            '/sample',
        ),
        null,
    );
    assert.equal(
        parsePreviewLayout(
            { ...draft, blocks: [{ ...block, visible: 1 }] },
            '/sample',
        ),
        null,
    );
});
