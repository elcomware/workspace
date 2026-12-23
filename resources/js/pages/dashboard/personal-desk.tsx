import { Head, usePage } from '@inertiajs/react';
import { useT } from '@/lib/i18n';
import { PersonalWork } from './personal-work';
import type { DashboardProps } from './types';

export default function PersonalDesk({
    today,
    overview: workspace,
}: {
    today: DashboardProps['today'];
    overview: NonNullable<
        Extract<DashboardProps, { view: 'mine' }>['overview']
    >;
}) {
    const { url } = usePage();
    const { t } = useT();
    const task =
        Number(new URLSearchParams(url.split('?')[1] ?? '').get('task')) ||
        undefined;

    return (
        <>
            <Head title={t('My work')} />
            <PersonalWork
                panel={{ ...workspace, today }}
                focus={task}
                key={task}
            />
        </>
    );
}
