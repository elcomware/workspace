// Structural regression: the approved Direction layout uses distinct, content-sized columns
// and the opt-in shared horizontal workspace navigation. Geometry is checked in the browser.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
const read = (name) =>
    readFileSync(new URL('../../' + name, import.meta.url), 'utf8');
const overview = read(
    'Modules/Strategy/resources/js/Components/strategy/OverviewSection.tsx',
);
const page = read('Modules/Strategy/resources/js/Pages/strategy/index.tsx');
const css = read('Modules/Strategy/resources/css/strategy.css');
await test('overview keeps the watchlist and perspectives in the metrics column, and decisions, on-track objectives and check-ins in the right column', () => {
    const left = overview.indexOf('className="dir-overview-main"');
    const right = overview.indexOf('className="dir-overview-side"');
    const metrics = overview.indexOf('className="dir-kpis"');
    const watch = overview.indexOf("t('Off track and at risk')");
    const perspectives = overview.indexOf("t('Progress by perspective')");
    const decisions = overview.indexOf('className="dir-overview-decisions"');
    const checkins = overview.indexOf("t('Recent check-ins')");
    const onTrackPanel = overview.indexOf('className="dir-overview-ontrack"');
    assert.ok(
        left >= 0 &&
            left < metrics &&
            metrics < watch &&
            watch < perspectives &&
            perspectives < right,
    );
    assert.ok(
        right < decisions &&
            decisions < onTrackPanel &&
            onTrackPanel < checkins,
    );
    assert.match(css, /grid-template-areas:[\s\S]*?['"]watch ontrack['"]/);
});
await test('Strategy uses the shared horizontal contextual navigation and the primary plan selector', () => {
    assert.match(page, /<WorkspaceNav[\s\S]*?horizontalHeader=/);
    assert.match(page, /\{planSwitcher\}/);
    assert.match(page, /<h1 className="sr-only">\{t\('Strategy'\)\}<\/h1>/);
});
await test('overview matches the approved composition with continuous metrics, structured risk columns, and flat activity rows', () => {
    assert.match(overview, /dir-watch-heading/);
    assert.match(overview, /dir-watch-type/);
    assert.match(overview, /continuous/);
    assert.match(css, /\.dir-overview \.dir-feed-row[\s\S]*?border-block-end:/);
    assert.match(
        page,
        /<header className="dir-page-head dir-page-head-horizontal">/,
    );
});

await test('shared tabs attach their selected content and the existing on-track preview fills the right column', () => {
    const tabs = read('resources/js/components/design-system/TabList.tsx');
    const nav = read('resources/js/components/design-system/WorkspaceNav.tsx');
    assert.match(tabs, /role="tablist"/);
    assert.match(tabs, /aria-selected/);
    assert.match(tabs, /ArrowRight/);
    assert.match(nav, /<TabList/);
    assert.match(nav, /role="tabpanel"/);
    assert.match(nav, /className="ew-tab-frame"/);
    assert.match(page, /className="dir-plan-meta"/);
    const onTrack = overview.indexOf('className="dir-overview-ontrack"');
    assert.match(page, /<QuotedWorkControl/);
    assert.doesNotMatch(overview, /className="dir-company-quotes"/);
    const mission = overview.indexOf("t('Mission and vision')");
    assert.ok(
        onTrack > overview.indexOf('className="dir-overview-side"') &&
            onTrack < mission,
    );
});
