import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { tableVisit } from '@/components/design-system/tableVisit';
import { usePage } from '@inertiajs/react';
import { TaskStatus, TaskOwner, TaskPriority } from './TaskFields';
import {
    DataTable,
    type DataColumn,
} from '@/components/design-system/DataTable';
import { groups, type Row, type ViewProps } from './model';

export function List(p: ViewProps) {
    const formatter = useFormat();
    const { t } = useT();
    const { url } = usePage();
    const page = p.info.page;
    const panel = p.query.has('task');
    const byId = new Map(p.rows.map((task) => [task.id, task]));
    const visible = page
        ? page.ids.flatMap((id) => byId.get(id) ?? [])
        : p.rows;
    const grouped = groups({ ...p, rows: visible });
    const headings = new Map(grouped.map(([name, rows]) => [rows[0].id, name]));
    const group = p.query.get('group');
    const groupLabel = (name: string) =>
        (group === 'phase' && name === 'No phase') ||
        (group === 'person' && name === 'Unassigned') ||
        (group === 'sprint' && name === 'Backlog')
            ? t(name)
            : name;
    const detailColumns: DataColumn<Row>[] = [
        {
            key: 'priority',
            label: t('Priority'),
            filter: true,
            facetLabel: (value) => t(value),
            value: (task) => task.priority,
            render: (task) => <TaskPriority p={p} t={task} />,
        },
        {
            key: 'due',
            label: t('Due'),
            phone: 'meta',
            value: (task) => task.due || '',
            render: (task) =>
                task.due ? formatter.date(task.due) : t('No due date'),
        },
        {
            key: 'points',
            label: t('Points'),
            value: (task) => task.points,
            render: (task) => formatter.number(task.points),
            align: 'right',
            sortable: false,
        },
    ];

    return (
        <div className={panel ? 'wk-compact' : 'wk-table'}>
            <DataTable<Row>
                id={`delivery-tasks-${p.project.id}`}
                title={t('Tasks')}
                rows={grouped.flatMap(([, rows]) => rows)}
                serverState={page?.state}
                onQueryChange={(q) => tableVisit(url, q, ['work'])}
                columns={[
                    {
                        key: 'title',
                        label: t('Task'),
                        phone: 'title',
                        value: (task) => task.title,
                        render: (task) => (
                            <button
                                type="button"
                                className="wk-link"
                                onClick={() => p.open(task.id)}
                            >
                                {group && headings.has(task.id) && (
                                    <small>
                                        {groupLabel(
                                            headings.get(task.id) ?? '',
                                        )}
                                    </small>
                                )}
                                {task.title}
                            </button>
                        ),
                    },
                    {
                        key: 'status',
                        label: t('Status'),
                        phone: 'meta',
                        filter: true,
                        facetLabel: (value) =>
                            t(value === 'Review' ? 'In review' : value),
                        value: (task) => task.status,
                        render: (task) => <TaskStatus p={p} t={task} />,
                    },
                    {
                        key: 'owner',
                        label: t('Owner'),
                        phone: 'meta',
                        filter: true,
                        value: (task) => p.person(task.assignee),
                        render: (task) => <TaskOwner p={p} t={task} />,
                    },
                    ...(!panel ? detailColumns : []),
                ]}
            />
        </div>
    );
}
