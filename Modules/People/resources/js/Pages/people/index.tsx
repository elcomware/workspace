import { Head, usePage } from '@inertiajs/react';
import { useView } from '@/hooks/use-view';
import { useT } from '@/lib/i18n';
import { Careers } from '../../Components/people/Careers';
import { PeopleDesk } from '../../Components/people/PeopleDesk';
import {
    makeCtx,
    peopleViews,
    type PeopleProps,
} from '../../Components/people/people-model';
import { TeamDesk } from '../../Components/people/TeamDesk';

export default function PeopleIndex(props: PeopleProps) {
    const [view] = useView(peopleViews, 'people');
    const { t } = useT();
    const titles: Record<string, string> = {
        people: t('People directory'),
        organisation: t('Organisation'),
        hiring: props.canManage ? t('Hiring') : t('People directory'),
        roles: t('Open roles'),
        team: t('Team'),
        careers: t('Careers'),
        onboarding: t('Onboarding'),
        leave: t('Annual leave'),
    };
    const { url } = usePage();
    const query = new URLSearchParams(
        url.includes('?') ? url.slice(url.indexOf('?') + 1) : '',
    );
    const open = query.get('open') ?? '';
    const c = makeCtx(props, open);

    return (
        <>
            <Head title={titles[view] ?? t('People directory')} />
            {view === 'team' ? (
                <TeamDesk key={'team-' + open} c={c} />
            ) : view === 'careers' ? (
                <Careers key={'careers-' + open} c={c} />
            ) : (
                <PeopleDesk key={view + '-' + open} c={c} view={view} />
            )}
        </>
    );
}
