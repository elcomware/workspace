import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) =>
    readFileSync(new URL('../../' + path, import.meta.url), 'utf8');
const page = read(
    'Modules/Integrations/resources/js/Pages/integrations/index.tsx',
);
const css = read('Modules/Integrations/resources/css/ecosystem.css');

await test('both ecosystem routes share the canonical connected tab panel', () => {
    assert.match(page, /className="ew-tab-frame eco-frame">\s*<TabList/);
    assert.match(
        page,
        /id="ecosystem-views"[\s\S]*?href: base[\s\S]*?href: base \+ '&tab=journey'[\s\S]*?attached/,
    );
    assert.match(
        page,
        /id="ecosystem-panel"\s+role="tabpanel"\s+aria-labelledby=\{'ecosystem-views-tab-' \+ active\}/,
    );
    assert.match(
        page,
        /className="ew-tab-panel">?[\s\S]*?<JourneyView[\s\S]*?<Architecture/,
    );
});

await test('system map shows actual modules, permissions, counts and local preview states', () => {
    assert.match(page, /className="eco-map-card eco-core-card"/);
    assert.match(page, /key !== 'finance' \|\| ecosystem.canReadFinance/);
    assert.match(page, /count: ecosystem.published/);
    assert.match(page, /count: active/);
    assert.match(page, /<ProviderMark provider=\{key\} \/>/);
    assert.match(
        page,
        /enabled\s+\?\s+t\('Preview on'\)\s+:\s+t\('Preview off'\)/,
    );
    assert.match(
        css,
        /\.eco-modules \{[^}]*grid-template-columns: repeat\(3, minmax\(0, 1fr\)\)/,
    );
    assert.match(css, /@container eco \(max-width: 720px\)/);
});

await test('infrastructure distinguishes production profile and optional storage', () => {
    assert.match(
        page,
        /Production profile services are planned; deployment is not verified/,
    );
    for (const name of [
        'PostgreSQL',
        'Redis',
        'File storage',
        'Object storage',
    ])
        assert.ok(page.includes(name));
    assert.match(page, /\[\s*'Object storage',\s*'Optional',\s*'objects'/);
});

await test('storage illustrations use local, dimensioned decorative artwork', () => {
    assert.match(
        page,
        /src=\{`\/brand\/illustrations\/storage\/\$\{artwork\}\.svg`\}/,
    );
    assert.match(page, /width=\{36\}\s+height=\{36\}\s+alt=""/);
    for (const asset of ['postgresql', 'redis', 'files', 'objects']) {
        const svg = read(
            'public/brand/illustrations/storage/' + asset + '.svg',
        );
        assert.match(svg, /viewBox="0 0 64 64"/);
        assert.match(svg, /<linearGradient/);
        assert.doesNotMatch(svg, /<script|<image|href="https?:/);
    }
});

await test('system map has local typography and connection hierarchy without changing shell tokens', () => {
    assert.match(
        css,
        /\.eco \.eco-map \.eco-map-card \.v-panel-head\.v-card-heading h2\s*\{[^}]*gap: 0\.95rem;[^}]*font-size: var\(--fs-xl\);[^}]*font-weight: 680;/,
    );
    assert.match(
        css,
        /\.eco-map \.eco-map-links \.v-button\s*\{[^}]*font-size: var\(--fs-lg\);[^}]*font-weight: 500;/,
    );
    assert.match(
        css,
        /\.eco-map \.eco-modules \.eco-module\s*\{[^}]*font-size: var\(--fs-lg\);[^}]*font-weight: 650;/,
    );
    assert.match(
        css,
        /\.eco-pipe span\s*\{[^}]*border-bottom: 2px solid var\(--trace\);/,
    );
    assert.match(
        css,
        /\.eco-map \.eco-providers\s*\{[^}]*align-content: start;/,
    );
});
