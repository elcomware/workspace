// Only the visitor's display preference is optional today. The privacy
// decision itself is stored without an identifier so it can be remembered.
export const privacyKey = 'ew-privacy-v1';
export const publicThemeKey = 'ew-theme-v2';

export type PrivacyPreferences = {
    rememberAppearance: boolean;
};

export const requiredOnly: PrivacyPreferences = { rememberAppearance: false };

export function readPrivacyPreferences(storage: Storage): PrivacyPreferences {
    try {
        const value: unknown = JSON.parse(
            storage.getItem(privacyKey) ?? 'null',
        );
        if (
            typeof value === 'object' &&
            value !== null &&
            'version' in value &&
            value.version === 1 &&
            'rememberAppearance' in value &&
            typeof value.rememberAppearance === 'boolean'
        ) {
            return { rememberAppearance: value.rememberAppearance };
        }
    } catch {
        // Blocked storage and malformed or outdated decisions are required-only.
    }
    return requiredOnly;
}

export function readPublicTheme(
    storage: Storage,
    fallback: 'light' | 'dark',
): 'light' | 'dark' {
    if (!readPrivacyPreferences(storage).rememberAppearance) return fallback;
    try {
        const stored = storage.getItem(publicThemeKey);
        return stored === 'light' || stored === 'dark' ? stored : fallback;
    } catch {
        return fallback;
    }
}

export function storePrivacyPreferences(
    storage: Storage,
    preferences: PrivacyPreferences,
    theme: 'light' | 'dark',
): boolean {
    try {
        if (!preferences.rememberAppearance) {
            storage.removeItem(publicThemeKey);
            // The language travels in the URL; remove the old unused key.
            storage.removeItem('ew-locale');
        }
        storage.setItem(
            privacyKey,
            JSON.stringify({ version: 1, ...preferences }),
        );
        if (preferences.rememberAppearance) {
            storage.setItem(publicThemeKey, theme);
        }
        return true;
    } catch {
        return false;
    }
}

export function rememberPublicTheme(storage: Storage, theme: 'light' | 'dark') {
    if (!readPrivacyPreferences(storage).rememberAppearance) return;
    try {
        storage.setItem(publicThemeKey, theme);
    } catch {
        // A display change still works for the current document.
    }
}
