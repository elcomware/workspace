import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const shared = read('resources/js/components/design-system/TabList.tsx');
const css = read('resources/js/components/design-system/tab-list.css');

await test('the canonical tab shape has two decorative angled layers and leaves the focus target unclipped', () => {
    assert.match(css, /--tab-shoulder:\s*var\(--r-sm\)/);
    assert.match(
        css,
        /\.ew-tab\[role='tab'\]::before[\s\S]*?clip-path:\s*polygon\(/,
    );
    assert.match(
        css,
        /\.ew-tab\[role='tab'\]::after[\s\S]*?clip-path:\s*polygon\(/,
    );
    assert.doesNotMatch(css, /\.ew-tab\[role='tab'\]\s*\{[^}]*clip-path:/);
    assert.match(
        css,
        /\[aria-selected='true'\]::after\s*\{[^}]*background:\s*var\(--surface\)/,
    );
    assert.match(css, /:focus-visible\s*\{[^}]*outline:/);
    assert.match(css, /flex-wrap:\s*nowrap/);
    assert.match(css, /overflow-x:\s*auto/);
    assert.match(css, /@media\s*\(forced-colors:\s*active\)/);
});

await test('disabled tabs cannot navigate or activate and keyboard movement skips them', () => {
    assert.match(shared, /disabled\?: boolean/);
    assert.match(shared, /'aria-disabled': item\.disabled/);
    assert.match(shared, /disabled=\{item\.disabled\}/);
    assert.match(shared, /item\.href && !item\.disabled/);
    assert.match(shared, /filter\(\(item\) => !item\.disabled\)/);
    assert.match(shared, /ArrowLeft/);
    assert.match(shared, /ArrowRight/);
    assert.match(shared, /Home/);
    assert.match(shared, /End/);
    assert.match(shared, /direction === 'rtl'/);
    assert.match(shared, /item\.badge != null/);
});

await test('legacy EditorTabs does not override the shared selected shape', () => {
    const legacy = read('resources/css/design-system/editor-tabs.css');
    assert.doesNotMatch(
        legacy,
        /\[aria-selected='true'\][^{]*\{[^}]*background:/,
    );
    assert.doesNotMatch(legacy, /\.ew-editor-tabs\s*\{[^}]*box-shadow:/);
    const page = read(
        'Modules/Publishing/resources/js/Components/pages/pages-screen.tsx',
    );
    assert.match(page, /className="pg-section-tabs"\s*attached/);
    assert.match(page, /className="pg-tabs pg-devices"\s*role="group"/);
});
