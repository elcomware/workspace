export type PageDraftScope = {
    user: string;
    organization: number;
    page: string;
};

export type ParkedPageDraft<T> = {
    scope: PageDraftScope;
    page: T;
    base: string;
};

export function matchesScope(a: PageDraftScope, b: PageDraftScope): boolean {
    return (
        a.user === b.user &&
        a.organization === b.organization &&
        a.page === b.page
    );
}

export type NavigationVisit = {
    method: string;
    url: URL;
    prefetch?: boolean;
};

export type ConfirmedDeparture =
    | { kind: 'switch'; page: string }
    | { kind: 'create' };

export function isAllowedEditorVisit(
    visit: NavigationVisit,
    origin: string,
    base: string,
    currentPage: string,
    confirmation: ConfirmedDeparture | null,
): boolean {
    if (visit.prefetch) return true;
    if (visit.url.origin !== origin) return false;
    const method = visit.method.toLowerCase();
    const path = visit.url.pathname;
    if (
        method === 'post' &&
        !visit.url.search &&
        ['draft', 'publish', 'unpublish'].some(
            (action) =>
                path ===
                base + '/page-builder/pages/' + currentPage + '/' + action,
        )
    )
        return true;
    if (
        confirmation?.kind === 'create' &&
        method === 'post' &&
        !visit.url.search &&
        path === base + '/page-builder/pages'
    )
        return true;
    return (
        confirmation?.kind === 'switch' &&
        method === 'get' &&
        path === base &&
        visit.url.searchParams.size === 2 &&
        visit.url.searchParams.get('view') === 'pages' &&
        visit.url.searchParams.get('page') === confirmation.page
    );
}

/** A saved response may normalize the submitted revision. Keep edits made while it was in flight. */
export function reconcileSavedPage<T>(
    submitted: T,
    current: T,
    canonical: T,
    serialize: (page: T) => string,
): { page: T; base: string } {
    return {
        page: serialize(current) === serialize(submitted) ? canonical : current,
        base: serialize(canonical),
    };
}
