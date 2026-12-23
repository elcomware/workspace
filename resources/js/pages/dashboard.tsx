import { Head } from '@inertiajs/react';
import { useT } from '@/lib/i18n';
import { Notebook } from './dashboard/notebook';
import { Overview } from './dashboard/overview';
import { RoleDesk } from './dashboard/role-desk';
import type { DashboardProps } from './dashboard/types';

/**
 * The director overview, staff role desk and private notebook. The server
 * resolves My Work with a workspace to the separate personal desk entry.
 */
export default function Dashboard({
    today,
    view,
    overview: workspace,
    week,
    notes,
}: DashboardProps) {
    const { t } = useT();
    const title =
        view === 'mine'
            ? 'My work'
            : view === 'notebook'
              ? 'Private notebook'
              : 'Dashboard';

    if (view !== 'overview' || !workspace) {
        return (
            <>
                <Head title={t(title)} />
                <Notebook week={week} notes={notes} />
            </>
        );
    }

    return (
        <>
            <Head title={t(title)} />
            {workspace.me.director ? (
                <Overview {...workspace} today={today} />
            ) : (
                <RoleDesk {...workspace} today={today} />
            )}
        </>
    );
}
