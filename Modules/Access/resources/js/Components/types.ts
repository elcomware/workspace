import type { ConfigurationReviewTarget } from '@/lib/configuration-review-target';
export type AccessLocation = {
    id: number;
    name: string;
    country: string;
    city: string;
    address: string | null;
    timezone: string;
};

export type AccessUnit = {
    id: number;
    parent_id: number | null;
    location_id: number | null;
    code: string;
    name: string;
    lead_id: number | null;
    officer_title: string | null;
    action_kind: string | null;
    charter: string | null;
};

export type AccessTeamMember = {
    id: number;
    member_id: number;
    starts: string;
    ends: string | null;
};

export type AccessTeam = {
    id: number;
    unit_id: number;
    name: string;
    lead_id: number | null;
    members: AccessTeamMember[];
};

export type AccessPermission = {
    id: number;
    code: string;
    description: string;
    can_delegate?: boolean;
};

export type AccessRole = {
    id: number;
    code: string;
    title: string;
    permission_ids: number[];
    permission_revision: string;
    editable: boolean;
    assignable?: boolean;
};

export type AccessAssignment = {
    id: number;
    member_id: number;
    role_id: number;
    role_title: string;
    unit_id: number | null;
    unit_name: string | null;
    team_id: number | null;
    team_name: string | null;
    starts: string;
    ends: string | null;
    active: boolean;
};

export type AccessMember = {
    id: number;
    user_id: number;
    name: string;
    email: string;
    status: string;
    joined_at: string | null;
};

export type AccessInvitation = {
    id: number;
    email: string;
    role_title: string;
    expires_at: string;
    accepted_at: string | null;
    expired: boolean;
};

export type AccessApprovalStep = {
    id: number;
    sequence: number;
    approver_id: number;
    decision: string;
    reason: string | null;
    decided_at: string | null;
    can_decide: boolean;
};

export type AccessApprovalRequest = {
    id: number;
    subject: string;
    requested_by: number;
    requested_at: string;
    status: string;
    steps: AccessApprovalStep[];
    configurationReview?: ConfigurationReviewTarget;
};

export type AccessAuditEvent = {
    id: number;
    actor_id: number | null;
    action: string;
    entity: string;
    record_id: number | null;
    request_id: string;
    occurred_at: string;
    changes: Record<string, unknown> | null;
};

export type PublicContact = {
    organisation: string;
    address: string;
    phone: string;
    email: string;
    socials: { label: string; url: string }[];
};

export type UnitActionTrail = {
    at: string;
    by: number;
    status: string;
    note: string;
};

export type UnitActionRow = {
    id: number;
    unit_id: number;
    year: number;
    indicator_id: number | null;
    project_id: number | null;
    kind: string;
    title: string;
    owner_id: number;
    reviewer_id: number;
    due_on: string;
    metric: string;
    target: number;
    actual: number;
    budget: number;
    note: string;
    evidence: string;
    review_note: string;
    status: string;
    trail: UnitActionTrail[];
    can_edit: boolean;
    can_review: boolean;
};

export type UnitObjective = {
    id: number;
    unit_id: number | null;
    unit: string;
    year: number;
    title: string;
    task: string;
    measure: string;
    target: number;
    actual: number | null;
    symbol: string;
};

export type UnitDeskData = {
    actions: UnitActionRow[];
    objectives: UnitObjective[];
    projects: { id: number; name: string }[];
    officers: number[];
    canCreate: number[];
    myUnitId: number | null;
};

export type AccessCapabilities = {
    manageOrganisation: boolean;
    manageUnits: boolean;
    manageTeams: boolean;
    manageRoles: boolean;
    manageInvitations: boolean;
    viewStaffInvitations: boolean;
    manageMembers: boolean;
    replaceRoles?: boolean;
    requestApproval: boolean;
    viewAudit: boolean;
};

export type AccessProfile = {
    display_name: string;
    phone: string;
    bio: string;
    theme: string;
    notify: {
        approvals?: boolean;
        invitations?: boolean;
    };
};

export type AccessPageProps = {
    organization: {
        id: number;
        name: string;
        slug: string;
        currency: string;
    };
    myMembershipId: number;
    myProfile: AccessProfile;
    locations: AccessLocation[];
    units: AccessUnit[];
    teams: AccessTeam[];
    permissions: AccessPermission[];
    roles: AccessRole[];
    invitableRoleIds: number[];
    assignments: AccessAssignment[];
    members: AccessMember[];
    invitations: AccessInvitation[];
    approvals: AccessApprovalRequest[];
    auditEvents: AccessAuditEvent[];
    contact: { draft: PublicContact; published: PublicContact };
    memberRoles: Record<number, { role_id: number; role_title: string }>;
    unitDesk: UnitDeskData;
    capabilities: AccessCapabilities;
};
