import { useFormat } from '@/lib/format';
import { Button } from '@/components/v11/Button';
import { SectionAction } from '@/components/v11/WorkspaceNav';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Segmented } from '@/components/v11/charts';
import { SplitPane } from '@/components/v11/SplitPane';
import { actionIcons } from '@/components/v11/actionIcons';
import { Combobox, MemberPicker } from '@/components/v11/Controls';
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
import '../../../css/work.css';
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
    const [error, setError] = useState('');
    const query = new URLSearchParams(url.split('?')[1]);
    const layout =
        query.get('layout') || (props.view === 'board' ? 'board' : 'list');
    const View =
        Object.entries(layouts).find(([id]) => id === layout)?.[1] ?? List;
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
        setError(res === true ? '' : String(res || 'Unable to save'));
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
    const [listTools, mountTools] = useState<HTMLDivElement | null>(null);
    useEffect(() => {
        const bar = toolbar.current;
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
                <View {...p} toolbarHost={listTools} />
            ) : (
                <p>No matching tasks.</p>
            )}
        </div>
    );
    return (
        <div className="wk wk-stack">
            <div ref={toolbar} className="wk-tools" data-layout={layout}>
                <div className="wk-scroll">
                    <Segmented
                        label="Work view"
                        items={Object.keys(layouts).map((id) => ({
                            id,
                            label: id[0].toUpperCase() + id.slice(1),
                        }))}
                        value={layout}
                        onChange={(v) => set('layout', v)}
                    />
                </div>
                {View === Timeline && (
                    <Combobox
                        label="Timeline zoom"
                        options={[
                            { value: 'day', label: 'Day' },
                            { value: 'week', label: 'Week' },
                            { value: 'month', label: 'Month' },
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
                            <actionIcons.add size={16} /> Add task
                        </Button>
                    </SectionAction>
                )}
                {View !== Sprint && (
                    <>
                        <span className="wk-small-filter">
                            <Combobox
                                label="Work filters"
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
                                                ? 'Options'
                                                : 'Filters') +
                                            ([
                                                query.get('owner'),
                                                query.get('iteration'),
                                                query.get('group'),
                                            ].filter(Boolean).length
                                                ? ' •'
                                                : ''),
                                    },
                                    { value: 'owner:', label: 'All assignees' },
                                    ...members.map((m) => ({
                                        value: 'owner:' + m.id,
                                        label:
                                            (m.id === query.get('owner')
                                                ? '✓ '
                                                : '') + m.name,
                                    })),
                                    {
                                        value: 'iteration:',
                                        label: 'All sprints',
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
                                                  label: 'No grouping',
                                              },
                                              {
                                                  value: 'group:phase',
                                                  label: 'Group by phase',
                                              },
                                              {
                                                  value: 'group:sprint',
                                                  label: 'Group by sprint',
                                              },
                                              {
                                                  value: 'group:person',
                                                  label: 'Group by assignee',
                                              },
                                          ]
                                        : []),
                                ]}
                            />
                        </span>
                        <div className="wk-wide-filters">
                            <MemberPicker
                                label="Filter by assignee"
                                value={query.get('owner') || ''}
                                members={members}
                                placeholder="All assignees"
                                onChange={(v) => set('owner', v)}
                            />
                            <Combobox
                                label="Filter by sprint"
                                options={[
                                    { value: '', label: 'All sprints' },
                                    ...Object.keys(info.sprints),
                                ]}
                                value={query.get('iteration') || ''}
                                onChange={(v) => set('iteration', v)}
                            />
                            {(View === Board || View === List) && (
                                <Combobox
                                    label="Group by"
                                    options={[
                                        { value: '', label: 'No grouping' },
                                        { value: 'phase', label: 'By phase' },
                                        { value: 'sprint', label: 'By sprint' },
                                        {
                                            value: 'person',
                                            label: 'By assignee',
                                        },
                                    ]}
                                    value={query.get('group') || ''}
                                    onChange={(v) => set('group', v)}
                                />
                            )}
                            <small>
                                {rows.length} tasks ·{' '}
                                {rows.reduce((n, t) => n + t.points, 0)} points
                            </small>
                        </div>
                    </>
                )}
                {View === List && (
                    <div className="ew-table dx-table-tools" ref={mountTools} />
                )}
            </div>
            {error && <p role="alert">{error}</p>}
            {panel ? (
                <SplitPane
                    id="delivery-task"
                    startLabel="Tasks"
                    endLabel="Task details"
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
                aria-label={calendar ? 'Previous month' : 'Previous week'}
            >
                ‹
            </Button>
            <Button
                title="Today"
                onClick={() =>
                    p.set(
                        calendar ? 'month' : 'offset',
                        calendar ? p.today : '',
                    )
                }
            >
                {calendar
                    ? date(formatter, iso(Math.floor(+d / 86400000)))
                    : 'Reset'}
            </Button>
            <Button
                onClick={() => shift(1)}
                aria-label={calendar ? 'Next month' : 'Next week'}
            >
                ›
            </Button>
        </div>
    );
}
