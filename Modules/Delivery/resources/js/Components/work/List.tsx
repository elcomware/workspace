import { useFormat } from '@/lib/format';
import { useWidth } from '@/components/v11/charts';
import { tableVisit } from '@/components/v11/tableVisit';
import { usePage } from '@inertiajs/react';
import { TaskStatus, TaskOwner, TaskPriority } from './TaskFields';
import { DataTable } from '@/components/v11/DataTable';
import { date } from '../delivery/desk-model';
import { groups, type Row, type ViewProps } from './model';
export function List(p: ViewProps & { toolbarHost?: HTMLElement | null }) {
    const formatter = useFormat();
    const { url } = usePage();
    const page = p.info.page;
    const [container, width] = useWidth<HTMLDivElement>();
    const mobile = width > 0 && width < 500;
    const panel = p.query.has('task') || mobile;
    const byId = new Map(p.rows.map((t) => [t.id, t]));
    const visible = page
        ? page.ids.flatMap((id) => byId.get(id) ?? [])
        : p.rows;
    const grouped = groups({ ...p, rows: visible });
    const headings = new Map(grouped.map(([name, rows]) => [rows[0].id, name]));
    return (
        <div ref={container} className={panel ? 'wk-compact' : 'wk-table'}>
            <DataTable
                title="Tasks"
                toolbarHost={p.toolbarHost}
                rows={grouped.flatMap(([, rows]) => rows)}
                serverState={page?.state}
                onQueryChange={(q) => tableVisit(url, q, ['work'])}
                columns={[
                    {
                        key: 'title',
                        label: 'Task',
                        value: (t: Row) => t.title,
                        render: (t: Row) => (
                            <button
                                className="wk-link"
                                onClick={() => p.open(t.id)}
                            >
                                {p.query.get('group') && headings.has(t.id) && (
                                    <small>{headings.get(t.id)}</small>
                                )}
                                {t.title}
                                {panel && (
                                    <small>
                                        {date(formatter, t.due)} · {t.priority}{' '}
                                        · {t.points} pts
                                    </small>
                                )}
                            </button>
                        ),
                    },
                    {
                        key: 'status',
                        label: mobile ? 'Status / Owner' : 'Status',
                        filter: true,
                        value: (t: Row) => t.status,
                        render: (t: Row) =>
                            mobile ? (
                                <div className="wk-mobile-cell">
                                    <TaskStatus p={p} t={t} />
                                    <TaskOwner p={p} t={t} />
                                </div>
                            ) : (
                                <TaskStatus p={p} t={t} />
                            ),
                    },
                    ...(mobile
                        ? []
                        : [
                              {
                                  key: 'owner',
                                  label: 'Owner',
                                  filter: true,
                                  value: (t: Row) => p.person(t.assignee),
                                  render: (t: Row) => <TaskOwner p={p} t={t} />,
                              },
                          ]),
                    ...(!panel
                        ? [
                              {
                                  key: 'priority',
                                  label: 'Priority',
                                  filter: true,
                                  value: (t: Row) => t.priority,
                                  render: (t: Row) => (
                                      <TaskPriority p={p} t={t} />
                                  ),
                              },
                              {
                                  key: 'due',
                                  label: 'Due',
                                  value: (t: Row) =>
                                      date(formatter, t.due, true),
                              },
                              {
                                  key: 'points',
                                  label: 'Points',
                                  value: (t: Row) => t.points,
                                  align: 'right' as const,
                                  sortable: false,
                              },
                          ]
                        : []),
                ]}
            />
        </div>
    );
}
