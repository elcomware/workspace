import { router, usePage } from '@inertiajs/react';

/**
 * The prototype's office routes several navigation items onto one screen
 * (crm / contacts / proposals all render Sales). Here each of those items is
 * the module's URL plus `?view=<id>`; this hook reads that id and switches it
 * client-side, so the sidebar highlights the right item and links are shareable.
 */
export function useView<T extends string>(
    allowed: readonly T[],
    fallback: T,
): [T, (next: T) => void] {
    const { url } = usePage();
    const query = url.includes('?') ? url.slice(url.indexOf('?') + 1) : '';
    const requested = new URLSearchParams(query).get('view');
    const view = (allowed as readonly string[]).includes(requested ?? '')
        ? (requested as T)
        : fallback;

    const setView = (next: T) => {
        const target = new URL(window.location.href);

        if (next === fallback) {
            target.searchParams.delete('view');
        } else {
            target.searchParams.set('view', next);
        }

        router.replace({
            url: target.pathname + target.search + target.hash,
            preserveScroll: true,
            preserveState: true,
        });
    };

    return [view, setView];
}
