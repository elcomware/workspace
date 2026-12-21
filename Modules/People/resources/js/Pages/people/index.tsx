import { Head, usePage } from '@inertiajs/react';
import { useView } from '@/hooks/use-view';
import { Careers } from '../../Components/people/Careers';
import { PeopleDesk } from '../../Components/people/PeopleDesk';
import {
    makeCtx,
    peopleViews,
    type PeopleProps,
} from '../../Components/people/people-model';
import { TeamDesk } from '../../Components/people/TeamDesk';

const titles: Record<string, string> = {
    team: 'Team',
    careers: 'Careers',
    onboarding: 'Onboarding',
};

export default function PeopleIndex(props: PeopleProps) {
    const [view] = useView(peopleViews, 'people');
    const { url } = usePage();
    const query = new URLSearchParams(
        url.includes('?') ? url.slice(url.indexOf('?') + 1) : '',
    );
    const open = query.get('open') ?? '';
    const c = makeCtx(props, open);

    return (
        <>
            <Head title={titles[view] ?? 'People & hiring'} />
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
