import { strict as assert } from 'node:assert';
import test from 'node:test';
import {
    cmsPreviewSource,
    cmsProofReady,
} from '../../resources/js/components/design-system/cms-preview-proof.ts';

await test('private token is independent from canonical published URL and rejects other origins', () => {
    const origin = 'https://workspace.example.test';
    assert.equal(
        cmsPreviewSource('/fr/', origin, 'nonce'),
        '/fr/?layout-preview=nonce',
    );
    assert.equal(
        cmsPreviewSource('/en/?layout-preview=old#story', origin),
        '/en/#story',
    );
    for (const path of [
        'https://third.example.test/',
        '//third.example.test/',
        '/\\third.example.test/',
        '#',
        'about:blank',
        '',
    ]) {
        assert.equal(cmsPreviewSource(path, origin, 'nonce'), '');
    }
});

await test('only matching same-origin child and token can receive a native draft', () => {
    const child = {};
    const origin = 'https://workspace.example.test';
    const ready = { source: child, origin, data: { layoutReady: 'nonce' } };
    assert.equal(cmsProofReady(ready, child, origin, 'nonce'), true);
    assert.equal(
        cmsProofReady({ ...ready, source: {} }, child, origin, 'nonce'),
        false,
    );
    assert.equal(
        cmsProofReady(
            { ...ready, origin: 'https://other.example.test' },
            child,
            origin,
            'nonce',
        ),
        false,
    );
    assert.equal(
        cmsProofReady(
            { ...ready, data: { layoutReady: 'wrong' } },
            child,
            origin,
            'nonce',
        ),
        false,
    );
    assert.equal(cmsProofReady(ready, null, origin, 'nonce'), false);
});
