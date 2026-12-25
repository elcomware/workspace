/** Derive a frame URL without ever encoding draft content into the public request. */
export function cmsPreviewSource(
    url: string,
    origin: string,
    token?: string,
): string {
    if (!url || !url.startsWith('/') || url.startsWith('//')) return '';
    try {
        const safe = new URL(url, origin);
        if (safe.origin !== origin) return '';
        safe.searchParams.delete('layout-preview');
        if (token) safe.searchParams.set('layout-preview', token);
        return safe.pathname + safe.search + safe.hash;
    } catch {
        return '';
    }
}

/** A page may receive unpublished copy only after its own frame, origin and
 * one-use handshake token have matched. */
export function cmsProofReady(
    event: Pick<MessageEvent, 'source' | 'origin' | 'data'>,
    child: MessageEventSource | null,
    origin: string,
    token: string,
): boolean {
    return Boolean(
        child &&
        event.source === child &&
        event.origin === origin &&
        event.data?.layoutReady === token,
    );
}
