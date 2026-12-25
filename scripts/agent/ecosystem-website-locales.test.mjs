import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFileSync } from 'node:fs';
import {
    websiteLocale,
    websiteLocaleLabel,
} from '../../Modules/Integrations/resources/js/Components/website-locale.ts';

const choices = [
    { tag: 'en-GB', label: 'English', href: '/en/' },
    { tag: 'fr-TG', label: 'Français', href: '/fr/' },
    { tag: 'ar-EG', label: 'العربية', href: '/site/studio/ar-EG' },
    { tag: 'pt-BR', label: 'Português', href: '/site/studio/pt-BR' },
    { tag: 'es-ES', label: 'Español', href: '/site/studio/es-ES' },
];

await test('three and five choices use supplied exact destinations', () => {
    for (const group of [choices.slice(0, 3), choices]) {
        for (const choice of group) {
            assert.equal(websiteLocale(group, choice.tag), choice);
            assert.equal(websiteLocale(group, 'en-GB', choice.tag), choice);
        }
    }
    assert.equal(websiteLocale(choices, 'fr-CA').href, '/fr/');
    assert.equal(websiteLocale(choices, 'AR_eg').label, 'العربية');
    assert.equal(websiteLocaleLabel(choices[0]), 'English (en-GB)');
    assert.equal(websiteLocaleLabel(choices[2]), 'العربية (ar-EG)');
    assert.equal(
        websiteLocaleLabel({
            tag: 'en-US',
            label: 'English',
            href: '/site/studio/en-US',
        }),
        'English (en-US)',
    );
    assert.equal(
        websiteLocaleLabel({
            tag: 'pt-BR',
            label: 'pt-BR',
            href: '/site/studio/pt-BR',
        }),
        'pt-BR',
    );
    assert.equal(websiteLocale(choices, 'ja-JP'), choices[0]);
});

await test('removed selection falls back to current, then canonical; empty has no public link', () => {
    assert.equal(
        websiteLocale(choices.slice(0, 3), 'fr-TG', 'pt-BR'),
        choices[1],
    );
    assert.equal(websiteLocale(choices.slice(0, 3), 'it', 'pt-BR'), choices[0]);
    assert.equal(websiteLocale([choices[3]], 'en-GB'), choices[3]);
    assert.equal(websiteLocale([], 'en-GB'), undefined);
});

await test('single shared dropdown uses labels and the authoritative selected link without changing preferences', () => {
    const component = readFileSync(
        new URL(
            '../../Modules/Integrations/resources/js/Components/WebsiteLocaleNavigation.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(component, /<Combobox/);
    assert.match(
        component,
        /value: option.tag,[\s\S]*?label: websiteLocaleLabel\(option\)/,
    );
    assert.match(component, /href=\{selected.href\}/);
    assert.match(component, /target="_blank"/);
    assert.doesNotMatch(
        component,
        /router\.|\/settings\/appearance|<select|href="\/(en|fr)/,
    );
});
