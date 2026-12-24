import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
const read = (name) =>
    readFileSync(new URL('../../' + name, import.meta.url), 'utf8');
const section = (name) =>
    read('Modules/Strategy/resources/js/Components/strategy/' + name + '.tsx');

await test('all eight tabs remain in existing shared shell and overview is independent', () => {
    const page = read('Modules/Strategy/resources/js/Pages/strategy/index.tsx');
    assert.match(page, /<WorkspaceNav[\s\S]+horizontalHeader=/);
    for (const [key, name] of [
        ['overview', 'Overview'],
        ['map', 'StrategyMap'],
        ['okrs', 'Okrs'],
        ['kpis', 'Kpis'],
        ['initiatives', 'Initiatives'],
        ['annual', 'AnnualPlan'],
        ['stakeholders', 'Stakeholders'],
        ['reviews', 'Reviews'],
    ]) {
        assert.match(
            page,
            new RegExp(
                "section === '" + key + "'[\\s\\S]*?<" + name + 'Section',
            ),
        );
    }
});
await test('shared visual grip remains separate from interactive separators', () => {
    const split = read('resources/js/components/design-system/SplitPane.tsx');
    const proof = read(
        'resources/js/components/design-system/PreviewFrame.tsx',
    );
    const grip = read('resources/js/components/design-system/ResizeGrip.tsx');
    assert.match(split, /role="separator"[\s\S]*?<ResizeGrip \/>/);
    assert.match(split, /setPointerCapture/);
    assert.match(split, /onKeyDown=\{keys\}/);
    assert.match(split, /!stacked/);
    assert.match(proof, /role="separator"[\s\S]*?<ResizeGrip/);
    assert.match(proof, /aria-orientation/);
    assert.match(grip, /EllipsisVertical/);
    assert.match(grip, /aria-hidden="true"/);
});
await test('review forms and export retain original routes and read-only status presentation', () => {
    const reviews = section('ReviewsSection');
    assert.match(reviews, /dir-review-register-row/);
    assert.match(reviews, /dir-review-followup/);
    assert.match(reviews, /onSubmit=\{addDecision\}/);
    assert.match(reviews, /onSubmit=\{addAction\}/);
    assert.match(reviews, /reviews\/\$\{selected.id\}\/export/);
    assert.match(reviews, /data.canManage/);
    assert.doesNotMatch(reviews, /type="checkbox"/);
});
await test('annual table preserves calendar targets and differentiates null attainment from zero', () => {
    const annual = section('AnnualPlanSection');
    assert.match(annual, /quarterlyActuals/);
    assert.match(annual, /quarterlyTargets/);
    assert.match(annual, /kpi.attainment !== null/);
    assert.match(annual, /attainment === null/);
    assert.match(annual, /<SegmentMeter/);
    assert.match(annual, /dir-annual-mobile-quarter-grid/);
});

await test('annual filters share a compact header and use the common dropdown', () => {
    const annual = section('AnnualPlanSection');
    const css = read('Modules/Strategy/resources/css/strategy-annual-plan.css');
    assert.match(annual, /actions=\{[\s\S]*?className="dir-annual-filters"/);
    assert.match(annual, /<Combobox[\s\S]*?onChange=\{setYear\}/);
    assert.match(annual, /<Combobox[\s\S]*?onChange=\{setUnitFilter\}/);
    assert.doesNotMatch(annual, /className="dir-chips"/);
    assert.match(css, /dir-annual-filters/);
});

await test('map does not repeat the overview foundation or duplicate objective status legend', () => {
    const map = section('StrategyMapSection');
    const overview = section('OverviewSection');
    assert.doesNotMatch(map, /strategy-map-foundation/);
    assert.match(overview, /Mission/);
    assert.match(overview, /Vision/);
    assert.match(map, /<HelpTip label=\{t\('Strategy map'\)\}>/);
    assert.match(map, /t\('Manage links'\)/);
    assert.match(map, /roundedRoute/);
    assert.doesNotMatch(map, /strategy-map-hint/);
    assert.doesNotMatch(map, /t\('Cause and effect strategy map'\)/);
});
