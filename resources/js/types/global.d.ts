import type { Auth } from '@/types/auth';

export type WorkspaceOrganization = {
    id: number;
    name: string;
    slug: string;
    currency: string;
};

export type WorkspaceContext = {
    organizations: WorkspaceOrganization[];
    currentOrganization: WorkspaceOrganization | null;
    permissions: string[];
    capabilities?: string[];
    navigation?: {
        canManagePeople: boolean;
        canViewDocuments?: boolean;
        canViewCommunications?: boolean;
        canViewConversations?: boolean;
        canViewSalesOrders?: boolean;
        canViewSalesPipeline?: boolean;
        canViewSalesContacts?: boolean;
        canViewSalesProposals?: boolean;
        canManageLearning?: boolean;
        canFacilitateLearning?: boolean;
        canAssignTasks: boolean;
        canManageControls?: boolean;
        canViewIndividualGrants?: boolean;
        canViewRoles?: boolean;
        canViewStaffAccounts?: boolean;
        canViewClientAccounts?: boolean;
        canViewClientInvitations?: boolean;
        canViewStaffInvitations?: boolean;
        canViewRoleAssignments?: boolean;
        canManageTeamAccess?: boolean;
        canManageEntities?: boolean;
        canManageClientSpaces?: boolean;
        canReadFinance?: boolean;
        canViewProcessHealth?: boolean;
        canOverseeContributions?: boolean;
    };
    role: string | null;
    unread: number;
    supportUnread?: number;
};

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            locale: string;
            translations: Record<string, string>;
            auth: Auth;
            sidebarOpen: boolean;
            workspace: WorkspaceContext;
            [key: string]: unknown;
        };
    }
}
