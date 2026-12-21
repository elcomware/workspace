// A brief is created only on submission. Keep this one-use summary in the
// current tab and pass an opaque reference, never the answers, in the URL.
const key = 'ew-discovery-brief';

export function attachDiscovery(url: URL, objective: string) {
    try {
        const id = crypto.randomUUID();
        sessionStorage.setItem(key, JSON.stringify({ id, objective }));
        url.hash = 'discovery-' + id;
        return true;
    } catch {
        return false;
    }
}

export function takeDiscovery() {
    if (!location.hash.startsWith('#discovery-')) return '';
    const id = location.hash.slice('#discovery-'.length);
    history.replaceState(
        history.state,
        '',
        location.pathname + location.search,
    );
    try {
        const item = JSON.parse(sessionStorage.getItem(key) ?? 'null');
        if (!id || item?.id !== id || typeof item.objective !== 'string')
            return '';
        sessionStorage.removeItem(key);
        return item.objective.slice(0, 2500);
    } catch {
        return '';
    }
}
