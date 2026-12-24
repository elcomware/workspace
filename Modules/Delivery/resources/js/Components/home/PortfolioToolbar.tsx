import { useT, type Translate } from '@/lib/i18n';
import { Button } from '@/components/design-system/Button';
import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { Segmented } from '@/components/design-system/charts';
import { Combobox } from '@/components/design-system/Controls';
import type { Workspace } from './model';
const stageKeys = ['Discover', 'Develop', 'Deploy', 'Complete'] as const;

export function portfolioStageLabel(t: Translate, value: string): string {
    return stageKeys.some((stage) => stage === value) ? t(value) : value;
}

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
    const { t } = useT();
    const layouts = [
        { id: 'list', label: t('Projects') },
        { id: 'timeline', label: t('Timeline') },
        { id: 'capacity', label: t('Workload') },
    ];
    const filters = Object.entries({
        all: t('All projects'),
        mine: t('My projects'),
        active: t('Active'),
        blocked: t('Blocked'),
        late: t('Overdue work'),
        shared: t('Client access'),
    }).map(([value, label]) => ({ value, label }));
    const key = 'delivery.views.' + p.organization.id + '.' + p.me;
    const [views, setViews] = useState<string[]>([]);
    useEffect(() => {
        try {
            const stored: unknown = JSON.parse(
                localStorage.getItem(key) || '[]',
            );
            setViews(
                Array.isArray(stored)
                    ? stored.filter(
                          (value): value is string => typeof value === 'string',
                      )
                    : [],
            );
        } catch {
            setViews([]);
        }
    }, [key]);
    return (
        <div className="dx-row dx-tools">
            <Segmented
                label={t('Portfolio layout')}
                items={layouts}
                value={mode}
                onChange={(v) => set('portfolio', v)}
            />
            <span className="dx-end" />
            <Combobox
                label={t('Filter')}
                value={filter}
                onChange={(v) => set('filter', v)}
                options={filters}
            />
            <Combobox
                label={t('Stage')}
                value={q.get('stage') || ''}
                onChange={(v) => set('stage', v)}
                options={[
                    { value: '', label: t('All stages') },
                    ...stageKeys.map((value) => ({
                        value,
                        label: portfolioStageLabel(t, value),
                    })),
                ]}
            />
            {views.length > 0 && (
                <Combobox
                    label={t('Saved views')}
                    value={views.includes(q.toString()) ? q.toString() : ''}
                    options={[
                        { value: '', label: t('Saved views') },
                        ...views.map((v, i) => {
                            const params = new URLSearchParams(v);
                            const layout = params.get('portfolio') || 'list';
                            const filterKey = params.get('filter') || 'all';
                            const stage = params.get('stage');
                            return {
                                value: v,
                                label: [
                                    String(i + 1),
                                    layouts.find(({ id }) => id === layout)
                                        ?.label ?? layout,
                                    filters.find(
                                        ({ value }) => value === filterKey,
                                    )?.label ?? filterKey,
                                    stage && portfolioStageLabel(t, stage),
                                ]
                                    .filter(Boolean)
                                    .join(' · '),
                            };
                        }),
                        { value: 'clear', label: t('Clear saved views') },
                    ]}
                    onChange={(v) => {
                        if (v === 'clear') {
                            setViews([]);
                            try {
                                localStorage.removeItem(key);
                            } catch {
                                // The current session can still clear its views.
                            }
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
                    try {
                        localStorage.setItem(key, JSON.stringify(updated));
                    } catch {
                        // Keep navigation available when storage is blocked.
                    }
                    router.get(
                        p.base + '?' + params,
                        {},
                        { preserveScroll: true },
                    );
                }}
            >
                {t('Save view')}
            </Button>
        </div>
    );
}
