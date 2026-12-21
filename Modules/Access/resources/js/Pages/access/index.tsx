import { Head } from '@inertiajs/react';
import { useView } from '@/hooks/use-view';
import { SettingsDesk } from '../../Components/desk/SettingsDesk';
import { UnitsDesk } from '../../Components/desk/UnitsDesk';
import type { AccessPageProps } from '../../Components/types';

// The prototype's office renders two screens from the Access module:
// Settings (default) and Business units (?view=units).
export default function AccessIndex(props: AccessPageProps) {
    const [view] = useView(['settings', 'units'] as const, 'settings');

    return (
        <>
            <Head title={view === 'units' ? 'Business units' : 'Settings'} />
            {view === 'units' ? (
                <UnitsDesk
                    organization={props.organization}
                    units={props.units}
                    members={props.members}
                    myMembershipId={props.myMembershipId}
                    unitDesk={props.unitDesk}
                />
            ) : (
                <SettingsDesk
                    organization={props.organization}
                    invitations={props.invitations}
                    contact={props.contact}
                    members={props.members}
                    roles={props.roles}
                    permissions={props.permissions}
                    memberRoles={props.memberRoles}
                    capabilities={props.capabilities}
                    myMembershipId={props.myMembershipId}
                />
            )}
        </>
    );
}
