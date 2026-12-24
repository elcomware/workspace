import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const grid = read('resources/js/pages/dashboard/layout.tsx');
const overview = read('resources/js/pages/dashboard/overview.tsx');
const insights = read('resources/js/pages/dashboard/insights.tsx');
const styles = read('resources/css/design-system/dashboard.css');

await test('director dashboard pairs its lower portfolio and delivery cards and preserves the separate staff branch', () => {
    assert.match(grid, /if \(lead\) \{[\s\S]*?db-layout-paired/);
    assert.match(grid, /className="dbx-priorities"[^]*?previewLimit=\{6\}/);
    assert.match(
        styles,
        /grid-template-areas:[^;]*?['"]portfolio delivery['"]/,
    );
    assert.match(grid, /data-show=\{insights \? 'insights' : 'work'\}/);
});

await test('director summaries use the shared compact KPI with real count and denominator', () => {
    assert.match(
        overview,
        /<KpiTile[\s\S]*?value=\{n\}[\s\S]*?total=\{total\}[\s\S]*?display="continuous"/,
    );
    assert.match(
        overview,
        /className="dbx-kpi-cell"\s+data-workspace=\{workspace\}/,
    );
});

await test('both true Dashboard view tabs attach to their panel while priority filtering stays a filter', () => {
    assert.match(
        overview,
        /className="ew-tab-frame dbx-delivery-tabs">\s*<TabList/,
    );
    assert.match(overview, /className="ew-tab-panel"\s*role="tabpanel"/);
    assert.match(insights, /className="ew-tab-frame dbx-chart">\s*<TabList/);
    assert.match(
        insights,
        /className="ew-tab-panel vz-fade"[\s\S]*?role="tabpanel"/,
    );
    const priorities = read('resources/js/pages/dashboard/day-plan.tsx');
    assert.match(priorities, /<Segmented\s+label=\{t\('Filter priorities'\)\}/);
});
