import { Head, usePage } from '@inertiajs/react';
import { useT } from '@/lib/i18n';
import { useView } from '@/hooks/use-view';
import { SettingsDesk, settingsTab } from '../../Components/desk/SettingsDesk';
import { UnitsDesk } from '../../Components/desk/UnitsDesk';
import type { AccessPageProps } from '../../Components/types';

// The prototype's office renders two screens from the Access module:
// Settings (default) and Business units (?view=units).
export default function AccessIndex(props: AccessPageProps) {
    const [view] = useView(['settings', 'units'] as const, 'settings');
    const { t } = useT();
    const active = settingsTab(usePage().url);
    const title =
        view === 'units'
            ? t('Business units')
            : active === 'access'
              ? t('Team access')
              : active === 'permissions'
                ? t('Permissions')
                : t('Organisation settings');

    return (
        <>
            <Head title={title} />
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
                    active={active}
                    approvals={props.approvals}
                    organization={props.organization}
                    invitations={props.invitations}
                    invitableRoleIds={props.invitableRoleIds}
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
