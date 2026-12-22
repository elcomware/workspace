import { Head, usePage } from '@inertiajs/react';
import { MyWork } from './dashboard/my-work';
import { Notebook } from './dashboard/notebook';
import { Overview } from './dashboard/overview';
import { Assignments, RoleDesk } from './dashboard/role-desk';
import type { DashboardProps } from './dashboard/types';

/**
 * The prototype's office "overview" (director dashboard, or the role desk for
 * other members), "mine" (?view=mine) and the private notebook (?view=notebook).
 */
export default function Dashboard({
    today,
    view,
    overview: workspace,
    week,
    notes,
}: DashboardProps) {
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

    const delivery = workspace.me.permissions.includes('delivery.manage');

    return (
        <>
            <Head title={title} />
            {view === 'mine' ? (
                delivery ? (
                    <MyWork
                        panel={{ ...workspace, today }}
                        focus={task}
                        key={task}
                    />
                ) : (
                    <Assignments
                        panel={{ ...workspace, today }}
                        focus={task}
                        key={task}
                    />
                )
            ) : workspace.me.director ? (
                <Overview {...workspace} today={today} />
            ) : (
                <RoleDesk {...workspace} today={today} />
            )}
        </>
    );
}
