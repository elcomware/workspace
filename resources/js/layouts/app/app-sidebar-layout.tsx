import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { staffNavigation } from '@/components/workspace/staff-navigation';
import { WorkspaceShell } from '@/components/workspace/workspace-shell';
import { useT } from '@/lib/i18n';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const {
        url,
        props: { workspace },
    } = usePage();
    const { t } = useT();
    const navigation = useMemo(
        () => staffNavigation(t, workspace, url),
        [workspace, t, url],
    );
    return (
        <WorkspaceShell navigation={navigation} breadcrumbs={breadcrumbs}>
            {children}
        </WorkspaceShell>
    );
}
