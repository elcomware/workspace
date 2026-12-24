import { DataTable } from '@/components/design-system/DataTable';
import type { Workspace } from './model';
export default function Capacity(p: Workspace) {
    const rows = p.members.map((m) => {
        const open = p.tasks.filter(
            (t) =>
                t.assignee === m.id &&
                p.projects.some((r) => r.id === t.projectId) &&
                t.status !== 'Done',
        );
        return {
            ...m,
            open: open.length,
            points: open.reduce((s, t) => s + t.points, 0),
            blocked: open.filter((t) => t.blocked).length,
            late: open.filter((t) => t.due && t.due < p.today).length,
        };
    });
    return (
        <DataTable
            title="Open work by person"
            rows={rows}
            columns={[
                { key: 'name', label: 'Team member', value: (r) => r.name },
                { key: 'tasks', label: 'Tasks', value: (r) => r.open },
                {
                    key: 'points',
                    label: 'Committed points',
                    value: (r) => r.points,
                },
                { key: 'blocked', label: 'Blocked', value: (r) => r.blocked },
                { key: 'late', label: 'Overdue', value: (r) => r.late },
            ]}
        />
    );
}
