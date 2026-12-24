import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (name) =>
    readFileSync(new URL('../../' + name, import.meta.url), 'utf8');
const panel = read('resources/js/components/design-system/Panel.tsx');
const styles = read('resources/css/design-system/primitives.css');
const nav = read('resources/js/components/workspace/staff-navigation.ts');

await test('card title bands use the existing shared workspace and state colours without printing the screen gradient', () => {
    assert.match(panel, /title \? ' v-card-heading'/);
    assert.match(
        styles,
        /@media screen\s*\{[\s\S]*?--card-heading-tone: var\(--ws\)/,
    );
    for (const tone of ['success', 'warning', 'danger', 'info']) {
        assert.match(
            styles,
            new RegExp(
                'tone-' +
                    tone +
                    '[\\s\\S]*?--card-heading-tone: var\\(--' +
                    tone +
                    '\\)',
            ),
        );
    }
    assert.match(styles, /linear-gradient\([\s\S]*?var\(--card-heading-tone\)/);
});

await test('Direction and Strategy use different functional navigation icons', () => {
    assert.match(nav, /name: t\('Direction'\),\s*icon: Compass/);
    assert.match(nav, /label: t\('Strategy'\),[\s\S]*?icon: Target/);
});
