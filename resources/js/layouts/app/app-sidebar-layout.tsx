import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { staffNavigation } from '@/components/workspace/staff-navigation';
import { WorkspaceShell } from '@/components/workspace/workspace-shell';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const { workspace } = usePage().props;
    const navigation = useMemo(() => staffNavigation(workspace), [workspace]);
    return (
        <WorkspaceShell navigation={navigation} breadcrumbs={breadcrumbs}>
            {children}
        </WorkspaceShell>
    );
}
