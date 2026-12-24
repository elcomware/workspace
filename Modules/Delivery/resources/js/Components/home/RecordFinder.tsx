import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useT } from '@/lib/i18n';
import { Combobox } from '@/components/design-system/Controls';
import type { Workspace } from './model';

export function RecordFinder({
    base,
    id,
    projects,
    performance,
    tasks,
    processNames,
    otherProjects = [],
}: Workspace) {
    const { t } = useT();
    if (!id) return <PortfolioRecordFinder base={base} />;
    const visible = projects
        .filter((p) => !id || p.id === id)
        .map((p) => ({
            id: p.id,
            code: p.code,
            tasks: tasks.filter((t) => t.projectId === p.id),
            ...performance[p.id],
        }));
    const options = [...visible, ...otherProjects].flatMap((p) => {
        const entry = (kind: string, title: string, path: string) => ({
            label: [p.code, translatedKind(kind, t), title].join(' · '),
            value: base + '?project=' + p.id + '&tab=' + path,
        });
        return [
            ...p.tasks.map((t) =>
                entry('Task', t.title, 'work&layout=list&task=' + t.id),
            ),
            ...(p.links ?? []).map((r) =>
                entry(
                    r.kind,
                    r.title,
                    'registers&kind=' +
                        encodeURIComponent(r.kind) +
                        '&record=' +
                        r.id,
                ),
            ),
            ...p.phases.flatMap((ph) => {
                const url = 'gates&phase=' + ph.id;
                return [
                    entry('Gate', ph.name, url),
                    ...(ph.items ?? []).map((title, i) =>
                        entry(
                            'Deliverable',
                            title,
                            url + '&deliverable=' + (i + 1),
                        ),
                    ),
                ];
            }),
            ...Object.entries(processNames ?? {}).map(([key, title]) =>
                entry('Process ' + key, title, 'matrix&process=' + key),
            ),
        ];
    });
    return (
        <span className="dx-finder">
            <Search size={15} aria-hidden />
            <Combobox
                label={t('Record')}
                placeholder={t('Find record')}
                value=""
                options={options}
                onChange={(url) => router.visit(url)}
            />
        </span>
    );
}

const registerKinds = new Set([
    'Task',
    'Gate',
    'Deliverable',
    'Risk',
    'Issue',
    'Assumption',
    'Constraint',
    'Decision',
    'Change',
    'Stakeholder',
    'Lesson',
    'Quality',
    'RACI',
    'Communication',
    'Procurement',
    'Report',
]);

function translatedKind(kind: string, t: (key: string) => string) {
    const process = /^Process ([0-9.]+)$/.exec(kind);
    if (process) return t('Process') + ' ' + process[1];
    return registerKinds.has(kind) ? t(kind) : kind;
}

type FinderItem = { code: string; kind: string; title: string; href: string };
type FinderResponse = { items: FinderItem[]; more: boolean };
type LoadedFinder = FinderResponse & {
    query: string;
    base: string;
    failed: boolean;
};

function PortfolioRecordFinder({ base }: { base: string }) {
    const { t } = useT();
    const [input, setInput] = useState('');
    const [loaded, setLoaded] = useState<LoadedFinder | null>(null);
    const query = input.trim();
    const enough = Array.from(query).length >= 2;
    const tooLong = Array.from(query).length > 80;
    const result =
        loaded?.query === query && loaded.base === base ? loaded : null;
    const pending = enough && !tooLong && !result;
    useEffect(() => {
        if (!enough || tooLong) return;
        const controller = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const params = new URLSearchParams({ q: query });
                const response = await fetch(
                    base + '/record-finder?' + params,
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        cache: 'no-store',
                        signal: controller.signal,
                    },
                );
                if (!response.ok) throw new Error('finder');
                const value = (await response.json()) as FinderResponse;
                if (
                    !Array.isArray(value.items) ||
                    typeof value.more !== 'boolean'
                )
                    throw new Error('finder');
                // Value is projected by the authenticated server; ensure only current
                // Delivery routes can be visited, even after stale account/org response.
                const items = value.items
                    .filter(
                        (item) =>
                            item &&
                            typeof item.code === 'string' &&
                            typeof item.kind === 'string' &&
                            typeof item.title === 'string' &&
                            typeof item.href === 'string' &&
                            item.href.startsWith(base + '?project='),
                    )
                    .slice(0, 25);
                if (!controller.signal.aborted)
                    setLoaded({
                        query,
                        base,
                        items,
                        more: value.more,
                        failed: false,
                    });
            } catch {
                if (!controller.signal.aborted)
                    setLoaded({
                        query,
                        base,
                        items: [],
                        more: false,
                        failed: true,
                    });
            }
        }, 200);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [base, enough, query, tooLong]);
    const emptyText = !enough
        ? t('Type at least two characters.')
        : tooLong
          ? t('Enter a shorter record search.')
          : pending
            ? t('Searching records…')
            : result?.failed
              ? t('Search unavailable. Edit your search to retry.')
              : t('No matches');
    return (
        <span className="dx-finder">
            <Search size={15} aria-hidden />
            <Combobox
                label={t('Record')}
                placeholder={t('Find record')}
                value=""
                options={(result?.items ?? []).map((item) => ({
                    label: [
                        item.code,
                        translatedKind(item.kind, t),
                        item.title,
                    ].join(' · '),
                    value: item.href,
                }))}
                remote={{
                    onSearch: (value) => {
                        // Reset when the canonical query changes, avoiding stale items
                        // and making reopen/clear intentional. Do not invalidate on
                        // whitespace-only changes to the same canonical query.
                        if (value.trim() !== query) setLoaded(null);
                        setInput(value);
                    },
                    pending,
                    emptyText,
                    notice: result?.more
                        ? t('More matches. Narrow your search.')
                        : undefined,
                }}
                onChange={(href) => router.visit(href)}
            />
        </span>
    );
}
