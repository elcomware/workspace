import { Button } from '@/components/v11/Button';
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Segmented } from '@/components/v11/charts';
import { Combobox } from '@/components/v11/Controls';
import type { Workspace } from './model';
export function PortfolioToolbar({
    p,
    mode,
    filter,
    q,
    set,
}: {
    p: Workspace;
    mode: string;
    filter: string;
    q: URLSearchParams;
    set: (key: string, value: string) => void;
}) {
    const key = 'delivery.views.' + p.organization.id + '.' + p.me;
    const [views, setViews] = useState<string[]>(() =>
        JSON.parse(localStorage.getItem(key) || '[]'),
    );
    return (
        <div className="dx-row dx-tools">
            <Segmented
                label="Portfolio layout"
                items={[
                    { id: 'list', label: 'Projects' },
                    { id: 'timeline', label: 'Timeline' },
                    { id: 'capacity', label: 'Workload' },
                ]}
                value={mode}
                onChange={(v) => set('portfolio', v)}
            />
            <span className="dx-end" />
            <Combobox
                label="Filter"
                value={filter}
                onChange={(v) => set('filter', v)}
                options={Object.entries({
                    all: 'All projects',
                    mine: 'My projects',
                    active: 'Active',
                    blocked: 'Blocked',
                    late: 'Overdue work',
                    shared: 'Client access',
                }).map(([value, label]) => ({ value, label }))}
            />
            <Combobox
                label="Stage"
                value={q.get('stage') || ''}
                onChange={(v) => set('stage', v)}
                options={[
                    { value: '', label: 'All stages' },
                    'Discover',
                    'Develop',
                    'Deploy',
                    'Complete',
                ]}
            />
            {views.length > 0 && (
                <Combobox
                    label="Saved views"
                    value={views.includes(q.toString()) ? q.toString() : ''}
                    options={[
                        { value: '', label: 'Saved views' },
                        ...views.map((v, i) => {
                            const params = new URLSearchParams(v);
                            return {
                                value: v,
                                label: [
                                    String(i + 1),
                                    params.get('portfolio') || 'Projects',
                                    params.get('filter') || 'All',
                                    params.get('stage'),
                                ]
                                    .filter(Boolean)
                                    .join(' · '),
                            };
                        }),
                        { value: 'clear', label: 'Clear saved views' },
                    ]}
                    onChange={(v) => {
                        if (v === 'clear') {
                            setViews([]);
                            localStorage.removeItem(key);
                        } else router.visit(p.base + '?' + v);
                    }}
                />
            )}
            <Button
                onClick={() => {
                    const params = new URLSearchParams(q);
                    params.set('portfolio', mode);
                    params.set('filter', filter);
                    params.sort();
                    const updated = [...new Set([...views, params.toString()])];
                    setViews(updated);
                    localStorage.setItem(key, JSON.stringify(updated));
                    router.get(
                        p.base + '?' + params,
                        {},
                        { preserveScroll: true },
                    );
                }}
            >
                Save view
            </Button>
        </div>
    );
}
