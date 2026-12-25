import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const shared = read('resources/js/components/design-system/TabList.tsx');
const css = read('resources/js/components/design-system/tab-list.css');

await test('the canonical tab shape has two decorative angled layers and leaves the focus target unclipped', () => {
    assert.match(css, /--tab-shoulder:\s*var\(--r-md\)/);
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

await test('locale editor and finance registers are real associated tab panels without changing filters', () => {
    const locale = read(
        'Modules/Publishing/resources/js/Components/locales/locales-screen.tsx',
    );
    const finance = read(
        'Modules/Finance/resources/js/Components/finance/InvoicesSection.tsx',
    );
    assert.match(
        locale,
        /<TabList[^]*?id="locale-settings"[^]*?attached[^]*?onChange=\{\(next\) => switchTab\(Number\(next\)\)\}/,
    );
    assert.match(
        locale,
        /id="locale-settings-panel"[^]*?role="tabpanel"[^]*?<Settings/,
    );
    assert.match(
        finance,
        /<TabList[^]*?id="finance-records"[^]*?attached[^]*?onChange=\{changeRecordTab\}/,
    );
    assert.match(
        finance,
        /id="finance-records-panel"[^]*?role="tabpanel"[^]*?<InvoiceRegister[^]*?<ProjectBalances[^]*?<ReceiptsTable/,
    );
    assert.match(finance, /<InvoiceDialogs b=\{b\}/);
});

await test('team content views retain permission gating and share the associated frame', () => {
    const team = read(
        'Modules/People/resources/js/Components/people/TeamDesk.tsx',
    );
    assert.match(
        team,
        /assign && \(\s*<TabList[^]*?id="team-views"[^]*?attached/,
    );
    assert.match(
        team,
        /id=\{assign \? 'team-views-panel' : undefined\}[^]*?role=\{assign \? 'tabpanel' : undefined\}/,
    );
    assert.match(team, /view === 'Workload'/);
    assert.match(team, /c\.canAssignTasks/);
});

await test('desktop tab chrome stays compact while coarse pointer targets reach 44 pixels', () => {
    assert.match(
        css,
        /--tab-height:\s*calc\(var\(--control-h-sm\) \+ 0\.125rem\)/,
    );
    assert.match(css, /min-block-size:\s*var\(--tab-height\)/);
    assert.match(css, /@media \(pointer: coarse\)[^]*?min-block-size:\s*44px/);
    assert.match(
        css,
        /--tab-touch-inset:\s*calc\(44px - var\(--tab-height\)\)/,
    );
    const ecosystem = read('Modules/Integrations/resources/css/ecosystem.css');
    assert.doesNotMatch(
        ecosystem,
        /ew-tab\[role='tab'\][^{]*\{[^}]*min-block-size:\s*2\.75rem/,
    );
});

await test('angled shoulders ease into the rounded host with small token corners and a safe polygon fallback', () => {
    assert.match(css, /--tab-corner:\s*var\(--r-xs\)/);
    assert.match(css, /@supports\s*\(clip-path:\s*shape\(/);
    assert.match(
        css,
        /curve to calc\(var\(--tab-shoulder\) \+ var\(--tab-corner\)\) 0/,
    );
    assert.match(css, /polygon\([^]*?var\(--tab-corner\)/);
});

await test('the tab shoulders meet the baseline tangentially rather than ending as square feet', () => {
    assert.match(css, /--tab-flare:\s*var\(--r-xs\)/);
    assert.match(
        css,
        /curve to var\(--tab-flare\) calc\(100% - var\(--tab-flare\)\) with\s+var\(--tab-flare\) 100%/,
    );
    assert.match(
        css,
        /curve to 100% 100% with\s+calc\(100% - var\(--tab-flare\)\) 100%/,
    );
});
