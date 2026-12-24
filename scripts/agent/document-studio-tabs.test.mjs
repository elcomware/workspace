import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const source = readFileSync(
    new URL(
        '../../Modules/Documents/resources/js/Pages/documents/index.tsx',
        import.meta.url,
    ),
    'utf8',
);

await test('Document Studio area and Compose section tabs use the canonical attached tab frame', () => {
    assert.match(source, /className="ew-tab-frame ds-area-frame">\s*<TabList/);
    assert.match(source, /id="studio-area"[^]*?attached[^]*?\{areaPanel\}/);
    assert.match(
        source,
        /id="studio-area-panel"[^]*?role="tabpanel"[^]*?className="ew-tab-panel ds-area-panel"/,
    );
    assert.match(
        source,
        /className="ew-tab-frame ds-compose-frame">\s*<TabList/,
    );
    assert.match(source, /id="studio"[^]*?attached/);
    for (const n of [0, 1, 2]) {
        assert.match(
            source,
            new RegExp(
                'id="studio-panel-' +
                    n +
                    '"[^]*?role="tabpanel"[^]*?aria-labelledby="studio-tab-' +
                    n +
                    '"[^]*?hidden=\\{section !== ' +
                    n +
                    '\\}',
            ),
        );
    }
});

await test('area tab changes preserve the existing draft and replacement state semantics', () => {
    assert.match(
        source,
        /setTab\(destination\);\s*notify\(''\);\s*setReplacement\(null\);/,
    );
    assert.match(source, /onChange=\{\(key\) => setSection\(Number\(key\)\)\}/);
    assert.match(source, /t\('Save draft'\)/);
    assert.match(source, /t\('Mark ready'\)/);
});
