import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fileLink } from '../../Modules/Portal/resources/js/Components/project/file-link.ts';

await test('portal file links are the same in SSR and browser hydration', () => {
    assert.equal(
        fileLink('/portal/example/projects/7/files/123?download=1#preview'),
        '/portal/example/projects/7/files/123?download=1#preview',
    );
    assert.equal(
        fileLink('https://files.example.test/a'),
        'https://files.example.test/a',
    );
    assert.equal(
        fileLink('http://files.example.test/a'),
        'http://files.example.test/a',
    );
});

await test('portal file link rejects unsafe or origin-relative tricks', () => {
    for (const value of [
        'javascript:alert(1)',
        'data:text/html,unsafe',
        '//outside.example.test/a',
        '/\\outside.example.test/a',
        'https://user:pass@files.example.test/a',
        'https://files.example.test/a\n',
        'not-a-link',
    ]) {
        assert.equal(fileLink(value), undefined, value);
    }
});
