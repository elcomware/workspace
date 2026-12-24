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
    assert.match(source, /defaultSize=\{32\}/);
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
