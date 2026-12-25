import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { test } from 'node:test';

const read = (name) =>
    readFileSync(
        new URL(
            '../../Modules/Strategy/resources/js/Pages/strategy/' +
                name +
                '.tsx',
            import.meta.url,
        ),
        'utf8',
    );

await test('scorecard uses the existing exact server projection and a real attribution tab panel', () => {
    const source = read('b4w-company-scorecard');
    assert.match(source, /review\?\.assessment \?\? pageAssessment/);
    assert.match(source, /value === null \? '—' : fmt\.decimal\(value\)/);
    assert.match(source, /<TabList/);
    assert.match(source, /id="b4w-attribution-panel"/);
    assert.match(source, /Object\.entries\(\s*assessment\.lenses\[lens\]/);
    assert.match(source, /row\.points\s*===\s*null/);
    assert.match(source, /'Known weight :known \/ :configured'/);
    assert.match(
        source,
        /'Both views attribute the same points\. Do not add them together\.'/,
    );
});

await test('prepared correction does not show stale movement or mutate immutable publication controls', () => {
    const source = read('b4w-company-scorecard');
    assert.match(source, /mode === 'published' && !review && movement/);
    assert.match(source, /publication &&\s*!review &&/);
    assert.match(
        source,
        /view \+ \(issuing \? '\/publications' : '\/review'\)/,
    );
    assert.match(
        source,
        /review \? \{ token: review\.token, reason \} : \{ year \}/,
    );
    assert.match(source, /required\s+maxLength=\{500\}/);
    assert.match(source, /currentRule !== null && !review/);
    assert.match(source, /canEditRules && !review/);
});

await test('rule editor keeps exact integer ppm validation, pin and version submission', () => {
    const source = read('b4w-company-rules');
    assert.match(source, /sum\(draft\[p\], fr\) === 1000000/);
    assert.match(source, /sum\(e\.leaves, fr\) === 1000000/);
    assert.match(source, /selected = new Set/);
    assert.match(source, /previous: current\?\.id \?\? null/);
    assert.match(source, /configuration,\s*pins,/);
    assert.match(source, /<TabList/);
    assert.match(source, /id="b4w-rule-panel"/);
});
