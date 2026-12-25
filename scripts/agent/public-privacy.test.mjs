import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    privacyKey,
    publicThemeKey,
    readPrivacyPreferences,
    readPublicTheme,
    rememberPublicTheme,
    requiredOnly,
    storePrivacyPreferences,
} from '../../resources/js/pages/site/lib/privacy.ts';

function memoryStorage() {
    const values = new Map();
    return {
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, value),
        removeItem: (key) => values.delete(key),
    };
}
await test('required-only default ignores legacy optional storage until explicit consent', () => {
    const storage = memoryStorage();
    storage.setItem(publicThemeKey, 'dark');
    assert.deepEqual(readPrivacyPreferences(storage), requiredOnly);
    assert.equal(readPublicTheme(storage, 'light'), 'light');
    rememberPublicTheme(storage, 'light');
    assert.equal(storage.getItem(publicThemeKey), 'dark');
    storage.setItem(privacyKey, '{"version":99,"rememberAppearance":true}');
    assert.deepEqual(readPrivacyPreferences(storage), requiredOnly);
});
await test('consent persists theme and withdrawal removes the optional values', () => {
    const storage = memoryStorage();
    assert.ok(
        storePrivacyPreferences(storage, { rememberAppearance: true }, 'dark'),
    );
    assert.equal(readPublicTheme(storage, 'light'), 'dark');
    rememberPublicTheme(storage, 'light');
    assert.equal(storage.getItem(publicThemeKey), 'light');
    storage.setItem('ew-locale', 'fr');
    assert.ok(storePrivacyPreferences(storage, requiredOnly, 'light'));
    assert.deepEqual(readPrivacyPreferences(storage), requiredOnly);
    assert.equal(storage.getItem(publicThemeKey), null);
    assert.equal(storage.getItem('ew-locale'), null);
    rememberPublicTheme(storage, 'dark');
    assert.equal(storage.getItem(publicThemeKey), null);
});
await test('malformed or inaccessible storage fails closed', () => {
    const storage = memoryStorage();
    storage.setItem(privacyKey, '{broken');
    assert.deepEqual(readPrivacyPreferences(storage), requiredOnly);
    const blocked = {
        getItem() {
            throw new Error('blocked');
        },
        setItem() {
            throw new Error('blocked');
        },
        removeItem() {
            throw new Error('blocked');
        },
    };
    assert.deepEqual(readPrivacyPreferences(blocked), requiredOnly);
    assert.equal(readPublicTheme(blocked, 'light'), 'light');
    assert.equal(
        storePrivacyPreferences(blocked, requiredOnly, 'light'),
        false,
    );
});
