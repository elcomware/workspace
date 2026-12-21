export const fileLink = (raw: string) => {
    try {
        const parsed = new URL(raw, location.origin);
        if (
            (/^https?:\/\//i.test(raw) ||
                (raw.startsWith('/') && parsed.origin === location.origin)) &&
            ['https:', 'http:'].includes(parsed.protocol)
        )
            return parsed.href;
    } catch {
        return;
    }
};
