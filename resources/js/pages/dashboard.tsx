import { Head, usePage } from '@inertiajs/react';
import { useView } from '@/hooks/use-view';
import { MyWork } from './dashboard/my-work';
import { Notebook } from './dashboard/notebook';
import { Overview } from './dashboard/overview';
import { Assignments, RoleDesk } from './dashboard/role-desk';
import type { DashboardProps, Panel } from './dashboard/types';

/**
 * The prototype's office "overview" (director dashboard, or the role desk for
 * other members), "mine" (?view=mine) and the private notebook (?view=notebook).
 */
export default function Dashboard({
    today,
    overview: workspace,
    week,
    notes,
}: DashboardProps) {
    const [view] = useView(['mine', 'notebook'] as const, 'overview');
    const { url } = usePage();
    const task =
        Number(new URLSearchParams(url.split('?')[1] ?? '').get('task')) ||
        undefined;
    const title =
        view === 'mine'
            ? 'My work'
            : view === 'notebook'
              ? 'Private notebook'
              : 'Dashboard';

    if (view === 'notebook' || !workspace) {
        return (
            <>
                <Head title={title} />
                <Notebook week={week} notes={notes} />
            </>
        );
    }

    const panel: Panel = { ...workspace, today };
    const delivery = workspace.me.permissions.includes('delivery.manage');

    return (
        <>
            <Head title={title} />
            {view === 'mine' ? (
                delivery ? (
                    <MyWork panel={panel} focus={task} key={task} />
                ) : (
                    <Assignments panel={panel} focus={task} key={task} />
                )
            ) : workspace.me.director ? (
                <Overview {...panel} />
            ) : (
                <RoleDesk {...panel} />
            )}
        </>
    );
}
