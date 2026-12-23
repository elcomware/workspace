// A link must render identically during SSR and hydration. Use an inert
// origin to validate a root-relative path, then preserve that path.
export const fileLink = (raw: string) => {
    for (const character of raw) {
        const code = character.charCodeAt(0);
        if (code <= 0x20 || code === 0x7f || character === '\\') return;
    }
    const origin = 'https://workspace.invalid';
    try {
        const parsed = new URL(raw, origin);
        if (parsed.username || parsed.password) return;
        if (raw.startsWith('/') && !raw.startsWith('//')) {
            return parsed.origin === origin ? raw : undefined;
        }
        if (
            /^https?:\/\//i.test(raw) &&
            ['https:', 'http:'].includes(parsed.protocol)
        ) {
            return parsed.href;
        }
    } catch {
        return;
    }
};
