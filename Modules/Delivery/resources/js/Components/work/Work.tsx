import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Button } from '@/components/design-system/Button';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Segmented } from '@/components/design-system/charts';
import { SplitPane } from '@/components/design-system/SplitPane';
import { actionIcons } from '@/components/design-system/actionIcons';
import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import { date, type Desk } from '../delivery/desk-model';
import type { Project } from '../delivery/types';
import { iso, type Details, type ViewProps } from './model';
import { List } from './List';
import { Board } from './Board';
import { Timeline } from './Timeline';
import { Calendar, monthStart } from './Calendar';
import { Workload } from './Workload';
import { Sprint } from './Sprint';
import { TaskPanel } from './TaskPanel';
import '@Modules/Delivery/resources/css/work.css';
const layouts = {
    list: List,
    board: Board,
    timeline: Timeline,
    calendar: Calendar,
    workload: Workload,
    sprint: Sprint,
};
export default function Work(
    props: Desk & { project: Project; work: unknown },
) {
    const { project, members, canManage, tasks, today } = props;
    const { url } = usePage();
    const { t } = useT();
    const [error, setError] = useState('');
    const query = new URLSearchParams(url.split('?')[1]);
    const requestedLayout = query.get('layout');
    const layout =
        requestedLayout && Object.hasOwn(layouts, requestedLayout)
            ? (requestedLayout as keyof typeof layouts)
            : props.view === 'board'
              ? 'board'
              : 'list';
    const View = layouts[layout];
    const viewLabels = {
        list: t('List'),
        board: t('Board'),
        timeline: t('Timeline'),
        calendar: t('Calendar'),
        workload: t('Workload'),
        sprint: t('Sprint'),
    };
    const set = (key: string, value: string) => {
        const q = new URLSearchParams(query);
        if (key === 'layout') {
            q.delete('quick');
            q.delete('find');
        }
        if (key !== 'task' && key !== 'zoom') q.delete('table');
        q.delete('moveTask');
        q.delete('moveDays');
        if (value) q.set(key, value);
        else q.delete(key);
        router.get(
            url.split('?')[0] + '?' + q,
            {},
            { preserveScroll: true, preserveState: true },
        );
        setError('');
    };
    const info = props.work as Details;
    const all = tasks
        .filter((t) => t.projectId === project.id)
        .map((t) => ({ ...info.rows[t.id], ...t }));
    const rows = all.filter(
        (t) =>
            (!query.get('owner') || t.assignee === query.get('owner')) &&
            (!query.get('iteration') || t.sprint === query.get('iteration')),
    );
    const post: ViewProps['post'] = async (path, data) => {
        const res = await props.send(path, data);
        setError(res === true ? '' : String(res || t('Unable to save')));
        return res === true;
    };
    const open = (id: string) => set('task', id);
    const p: ViewProps = {
        all,
        rows,
        project,
        members,
        today,
        info,
        post,
        send: props.send,
        query,
        set,
        open,
        edit: canManage,
        save: (data) => post('/work/' + project.id, data),
        person: (id) => members.find((m) => m.id === id)?.name || 'Unassigned',
    };
    const selected = all.find((t) => t.id === query.get('task'));
    const toolbar = useRef<HTMLDivElement>(null);
    const viewScroll = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const bar = layout === 'list' ? viewScroll.current : toolbar.current;
        if (!bar) return;
        const selected = bar.querySelector<HTMLElement>(
            '.vz-seg [aria-pressed=true]',
        );
        if (!selected) return;
        const reveal = () => {
            const rect = selected.getBoundingClientRect();
            const box = bar.getBoundingClientRect();
            if (rect.left < box.left || rect.right > box.right) {
                bar.scrollLeft +=
                    rect.left - box.left - (box.width - rect.width) / 2;
            }
        };
        const observer = new ResizeObserver(reveal);
        observer.observe(bar);
        return () => observer.disconnect();
    }, [layout]);
    const panel = selected || (canManage && query.get('task') === 'new');
    const body = (
        <div className="wk-stack">
            {rows.length ||
            View === Board ||
            View === Sprint ||
            View === List ? (
                <View {...p} />
            ) : (
                <p>{t('No matching tasks.')}</p>
            )}
        </div>
    );
    return (
        <div className={`wk wk-stack${View === List ? ' wk-work-list' : ''}`}>
            <div ref={toolbar} className="wk-tools" data-layout={layout}>
                <div ref={viewScroll} className="wk-scroll">
                    <Segmented
                        label={t('Work view')}
                        items={Object.entries(viewLabels).map(
                            ([id, label]) => ({
                                id,
                                label,
                            }),
                        )}
                        value={layout}
                        onChange={(v) => set('layout', v)}
                    />
                </div>
                {View === Timeline && (
                    <Combobox
                        label={t('Timeline zoom')}
                        options={[
                            { value: 'day', label: t('Day') },
                            { value: 'week', label: t('Week') },
                            { value: 'month', label: t('Month') },
                        ]}
                        value={query.get('zoom') || 'week'}
                        onChange={(v) => set('zoom', v)}
                    />
                )}
                {(View === Calendar || View === Workload) && (
                    <Range p={p} calendar={View === Calendar} />
                )}
                {canManage && (
                    <SectionAction>
                        <Button variant="primary" onClick={() => open('new')}>
                            <actionIcons.add size={16} aria-hidden="true" />{' '}
                            {t('Add task')}
                        </Button>
                    </SectionAction>
                )}
                {View !== Sprint && (
                    <>
                        <span className="wk-small-filter">
                            <Combobox
                                label={t('Work filters')}
                                value=""
                                onChange={(v) => {
                                    const [key, ...rest] = v.split(':');
                                    set(key, rest.join(':'));
                                }}
                                options={[
                                    {
                                        value: '',
                                        label:
                                            (View === List
                                                ? t('View options')
                                                : t('Filters')) +
                                            ([
                                                query.get('owner'),
                                                query.get('iteration'),
                                                query.get('group'),
                                            ].filter(Boolean).length
                                                ? ' •'
                                                : ''),
                                    },
                                    {
                                        value: 'owner:',
                                        label: t('All assignees'),
                                    },
                                    ...members.map((m) => ({
                                        value: 'owner:' + m.id,
                                        label:
                                            (m.id === query.get('owner')
                                                ? '✓ '
                                                : '') + m.name,
                                    })),
                                    {
                                        value: 'iteration:',
                                        label: t('All sprints'),
                                    },
                                    ...Object.keys(info.sprints).map((n) => ({
                                        value: 'iteration:' + n,
                                        label:
                                            (n === query.get('iteration')
                                                ? '✓ '
                                                : '') + n,
                                    })),
                                    ...(View === Board || View === List
                                        ? [
                                              {
                                                  value: 'group:',
                                                  label: t('No grouping'),
                                              },
                                              {
                                                  value: 'group:phase',
                                                  label: t('Group by phase'),
                                              },
                                              {
                                                  value: 'group:sprint',
                                                  label: t('Group by sprint'),
                                              },
                                              {
                                                  value: 'group:person',
                                                  label: t('Group by assignee'),
                                              },
                                          ]
                                        : []),
                                ]}
                            />
                        </span>
                        <div className="wk-wide-filters">
                            <MemberPicker
                                label={t('Filter by assignee')}
                                value={query.get('owner') || ''}
                                members={members}
                                placeholder={t('All assignees')}
                                onChange={(v) => set('owner', v)}
                            />
                            <Combobox
                                label={t('Filter by sprint')}
                                options={[
                                    { value: '', label: t('All sprints') },
                                    ...Object.keys(info.sprints),
                                ]}
                                value={query.get('iteration') || ''}
                                onChange={(v) => set('iteration', v)}
                            />
                            {(View === Board || View === List) && (
                                <Combobox
                                    label={t('Group by')}
                                    options={[
                                        { value: '', label: t('No grouping') },
                                        {
                                            value: 'phase',
                                            label: t('By phase'),
                                        },
                                        {
                                            value: 'sprint',
                                            label: t('By sprint'),
                                        },
                                        {
                                            value: 'person',
                                            label: t('By assignee'),
                                        },
                                    ]}
                                    value={query.get('group') || ''}
                                    onChange={(v) => set('group', v)}
                                />
                            )}
                            {View !== List && (
                                <small>
                                    {rows.length} tasks ·{' '}
                                    {rows.reduce(
                                        (n, task) => n + task.points,
                                        0,
                                    )}{' '}
                                    points
                                </small>
                            )}
                        </div>
                    </>
                )}
            </div>
            {error && <p role="alert">{error}</p>}
            {panel ? (
                <SplitPane
                    id="delivery-task"
                    startLabel={t('Tasks')}
                    endLabel={t('Task details')}
                    defaultSize={57}
                    stackBelow={700}
                    start={body}
                    end={
                        <TaskPanel
                            key={selected?.id ?? 'new'}
                            {...p}
                            task={selected}
                        />
                    }
                />
            ) : (
                body
            )}
        </div>
    );
}

function Range({ p, calendar }: { p: ViewProps; calendar: boolean }) {
    const formatter = useFormat();
    const { t } = useT();
    const d = monthStart(p);
    const shift = (n: number) => {
        if (calendar)
            p.set(
                'month',
                iso(
                    Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + n, 1) /
                        86400000,
                ),
            );
        else p.set('offset', String((Number(p.query.get('offset')) || 0) + n));
    };
    return (
        <div className="wk-range">
            <Button
                onClick={() => shift(-1)}
                aria-label={calendar ? t('Previous month') : t('Previous week')}
            >
                ‹
            </Button>
            <Button
                title={t('Today')}
                onClick={() =>
                    p.set(
                        calendar ? 'month' : 'offset',
                        calendar ? p.today : '',
                    )
                }
            >
                {calendar
                    ? date(formatter, iso(Math.floor(+d / 86400000)))
                    : t('Reset')}
            </Button>
            <Button
                onClick={() => shift(1)}
                aria-label={calendar ? t('Next month') : t('Next week')}
            >
                ›
            </Button>
        </div>
    );
}
