/** Only in-app relative links are eligible for a deterministic return. */
function internalUrl(href: string): URL | undefined {
    if (!href.startsWith('/') || href.startsWith('//') || href.includes('\\'))
        return;
    for (let i = 0; i < href.length; i++) {
        const code = href.charCodeAt(i);
        if (code < 32 || code === 127) return;
    }
    const path = href.split(/[?#]/, 1)[0];
    const parsed = new URL(href, 'https://workspace.invalid');
    if (
        parsed.origin !== 'https://workspace.invalid' ||
        parsed.pathname !== path ||
        /%(?:2f|5c|00)/i.test(path)
    )
        return;
    return parsed;
}

/** Keep a return inside an exact known parent path; copy only allowed query values. */
export function scopedReturnHref(
    fallback: string,
    origin: string | undefined,
    allowed: Readonly<Record<string, (value: string) => boolean>>,
): string | undefined {
    const parent = internalUrl(fallback);
    if (!parent) return;
    const from = origin ? internalUrl(origin) : undefined;
    if (from?.pathname === parent.pathname) {
        for (const [key, valid] of Object.entries(allowed)) {
            const values = from.searchParams.getAll(key);
            if (
                values.length === 1 &&
                values[0].length <= 120 &&
                valid(values[0])
            )
                parent.searchParams.set(key, values[0]);
        }
    }
    return parent.pathname + parent.search;
}

/** Navigation identity, not an authorization decision. Query filters are not peers. */
export function locateWorkspaceHref(href: string): {
    path: string;
    view: string;
} {
    const [path, query = ''] = href.split('#')[0].split('?');
    const params = new URLSearchParams(query);
    const view = params.get('view') ?? params.get('section') ?? '';
    if (path === '/dashboard' && view === 'mine') {
        const taskContext = [
            'work_tab',
            'work_mode',
            'work_filter',
            'work_page',
            'assigned_page',
            'task',
            'goal',
            'agenda_month',
        ].some((key) => params.has(key));
        return { path, view: taskContext ? 'mine-tasks' : 'mine' };
    }
    if (/^\/work\/[^/]+\/my-work\/calendar$/.test(path))
        return { path, view: 'calendar' };
    if (/^\/work\/[^/]+\/strategy\/contributions$/.test(path))
        return {
            path,
            view:
                params.get('source') === 'my-work'
                    ? 'my-work'
                    : 'contributions',
        };
    if (/^\/work\/[^/]+\/access$/.test(path)) {
        const tab = params.get('tab');
        return {
            path,
            view:
                params.get('view') === 'units'
                    ? 'units'
                    : tab === 'access' || tab === 'permissions'
                      ? tab
                      : '',
        };
    }
    if (/^\/work\/[^/]+\/finance$/.test(path))
        return { path, view: params.get('section') ?? '' };
    return { path, view };
}

export type WorkspaceCrumb = { title: string; href?: string };

/** Scope optional feature-supplied breadcrumb links to this workspace. */
export function safeWorkspaceHref(
    href: string | undefined,
    organization?: string,
): string | undefined {
    if (!href) return;
    const url = internalUrl(href);
    if (!url) return;
    const path = url.pathname;
    if (path === '/dashboard') {
        const organizations = url.searchParams.getAll('organization');
        if (
            organizations.length > 1 ||
            (organizations.length === 1 && organizations[0] !== organization)
        )
            return;
    } else if (
        path !== '/work' &&
        !path.startsWith('/settings/') &&
        !(
            organization &&
            (path === `/work/${organization}` ||
                path.startsWith(`/work/${organization}/`))
        )
    )
        return;
    return path + url.search;
}

/** Prefer explicit scoped context; a placeholder or duplicate label cannot replace a real leaf. */
export function buildWorkspaceTrail(
    home: WorkspaceCrumb,
    current: string,
    parent: WorkspaceCrumb | undefined,
    provided: readonly WorkspaceCrumb[],
    organization?: string,
): WorkspaceCrumb[] {
    const explicit =
        provided.length > 1 &&
        provided
            .slice(0, -1)
            .some((item) => safeWorkspaceHref(item.href, organization))
            ? provided
            : [];
    const candidates = explicit.length
        ? explicit
        : [...(parent ? [parent] : []), { title: current }];
    const trail: WorkspaceCrumb[] = [
        { title: home.title, href: safeWorkspaceHref(home.href, organization) },
    ];
    for (const [index, item] of candidates.entries()) {
        if (!item.title.trim()) continue;
        const last = index === candidates.length - 1;
        const href = last
            ? undefined
            : safeWorkspaceHref(item.href, organization);
        if (!last && !href) continue;
        if (trail.at(-1)?.title === item.title) {
            if (last) trail[trail.length - 1] = { title: item.title };
            continue;
        }
        trail.push({ title: item.title, href });
    }
    return trail;
}
