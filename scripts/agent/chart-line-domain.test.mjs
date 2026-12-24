import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFileSync } from 'node:fs';
import { lineDomain } from '../../resources/js/components/design-system/chart-line-domain.ts';

await test('line domain honours the true actual and target and reveals trend variation', () => {
    const domain = lineDomain([80, 82, 86, 88, 90, 92]);
    assert.ok(domain.min >= 70 && domain.min <= 80);
    assert.ok(domain.max >= 92 && domain.max <= 100);
    assert.ok(domain.ticks.length >= 3 && domain.ticks.length <= 8);
});
await test('line domain retains negative, zero, tiny, and constant values', () => {
    for (const values of [
        [-8, -5, -2],
        [-2, 0, 3],
        [0, 0],
        [90, 90],
        [0.0001, 0.0002],
        [1e-7, 2e-7],
    ]) {
        const domain = lineDomain(values);
        assert.ok(domain.min <= Math.min(...values));
        assert.ok(domain.max >= Math.max(...values));
        assert.ok(domain.min < domain.max);
        assert.ok(domain.ticks.every(Number.isFinite));
    }
});
await test('the new line mode is opt-in and does not alter area or bar fills', () => {
    const chart = readFileSync(
        new URL(
            '../../resources/js/components/design-system/charts.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(chart, /kind === 'line' \? lineDomain\(samples\) : null/);
    assert.match(chart, /kind === 'area' && n > 1/);
    assert.match(chart, /kind === 'bars' &&/);
    assert.match(chart, /kind !== 'line' && empty/);
    assert.match(chart, /strokeDasharray:/);
});
