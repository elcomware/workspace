import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const source = readFileSync(
    new URL(
        '../../Modules/Strategy/resources/js/Components/strategy/UnitsSection.tsx',
        import.meta.url,
    ),
    'utf8',
);

await test('business units retain a real selectable hierarchy with a compact split and search', () => {
    assert.match(source, /defaultSize=\{28\}/);
    assert.match(source, /type="search"/);
    assert.match(source, /<TreeRow/);
    assert.match(source, /onSelect=\{\(\) => onSelectId\(u\.id\)\}/);
});

await test('the scorecard exposes the actual counts, progress, and record actions', () => {
    assert.match(source, /t\('Average objective progress'\)/);
    assert.match(
        source,
        /formatter\.number\(\s*selected\.objectiveCount,?\s*\)/,
    );
    assert.match(source, /formatter\.number\(\s*selected\.kpiCount,?\s*\)/);
    assert.match(source, /onOpenObjective\(\s*o\.id,?\s*\)/);
    assert.match(source, /onOpenKpi\(\s*k\.id,?\s*\)/);
    assert.match(source, /fmtNum\(\s*formatter,\s*k\.actual,\s*k\.unit,?\s*\)/);
    assert.match(source, /fmtNum\(\s*formatter,\s*k\.target,\s*k\.unit,?\s*\)/);
});

const css = readFileSync(
    new URL(
        '../../Modules/Strategy/resources/css/strategy-units.css',
        import.meta.url,
    ),
    'utf8',
);
await test('approved visual hierarchy uses an unboxed page heading, organisation root, selected unit header and continuous meters', () => {
    assert.match(source, /<header className="dir-units-heading">/);
    assert.match(source, /className="dir-units-organisation"/);
    assert.match(source, /\{orgName\}/);
    assert.match(source, /\(byParent.get\(null\) \?\? \[\]\)\[0\]/);
    assert.match(source, /className="dir-units-selected-title"/);
    assert.match(source, /<h2>\{selected.name\}<\/h2>/);
    assert.match(source, /<SegmentMeter\s+continuous/);
    assert.match(css, /\.dir-units-heading h1\s*\{[^}]*var\(--fs-3xl\)/);
    assert.match(
        css,
        /\.dir-units \.dir-units-record\s*\{[^}]*box-shadow:\s*none/,
    );
});
