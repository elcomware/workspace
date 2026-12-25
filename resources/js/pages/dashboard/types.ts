import { type Formatter } from '@/lib/format';
import type { JSONContent } from '@tiptap/react';

export type Lane = 'Backlog' | 'To do' | 'In progress' | 'Review' | 'Done';
export type Phase = 'Discover' | 'Develop' | 'Deploy' | 'Complete';
export type Priority = 'Low' | 'Medium' | 'High';

export type Tally = { count: number; total: number };

export type Project = {
    id: number;
    code: string;
    name: string;
    client: string;
    status: string;
    phase: Phase;
    leadMemberId: number | null;
    leadName: string | null;
    starts: string | null;
    due: string | null;
    lanes: { id: number; name: string; status: Lane }[];
};

export type Task = {
    id: number;
    projectId: number;
    laneId: number;
    title: string;
    description: string;
    status: Lane;
    priority: Priority;
    points: number;
    starts: string | null;
    due: string | null;
    assigneeMemberId: number | null;
    assigneeName: string | null;
    sprint: string | null;
    done: boolean;
};

export type PriorityItem = {
    key: string;
    group: string;
    icon: string;
    title: string;
    detail: string;
    href: string;
    date: string | null;
    ownerMemberId: number | null;
    blocker: string | null;
    review: boolean;
    urgent: boolean;
    priority: Priority | null;
};

export type ScorecardArea = {
    name: string;
    reported: number;
    total: number;
    progress: number | null;
    commitmentsMet: number;
    commitmentsTotal: number;
};

export type Workspace = {
    organization: { name: string; slug: string; currency: string };
    me: {
        memberId: number | null;
        name: string;
        role: string;
        permissions: string[];
        director: boolean;
    };
    members: { id: number; name: string }[];
    portfolio: { projects: Project[]; tasks: Task[] };
    pipeline: {
        openLeads: Tally;
        wonLeads: Tally;
        proposalsAwaitingDecision: Tally;
    };
    scorecard: {
        year: number;
        planName: string | null;
        areas: ScorecardArea[];
        commitmentsMet: number;
        commitmentsShortfall: number;
        commitmentsUnreported: number;
    };
    priorities: PriorityItem[];
    desk: Record<
        | 'applications'
        | 'onboarding'
        | 'leave'
        | 'invoices'
        | 'support'
        | 'campaigns'
        | 'approvals'
        | 'unread',
        Tally
    >;
};

export type PersonalLink = { id: number; label: string };
export type PersonalItem = {
    id: number;
    title: string;
    due_on: string;
    status: 'todo' | 'in_progress' | 'done' | 'skipped';
    version: number;
    timezone: string;
    startUtc: string | null;
    endUtc: string | null;
    contribution: PersonalLink | null;
    project: PersonalLink | null;
    contribution_unavailable: boolean;
    project_unavailable: boolean;
};
export type PersonalPage = {
    items: PersonalItem[];
    agenda?: PersonalItem[];
    agenda_month?: string;
    month_counts?: { date: string; count: number }[];
    total: number;
    page: number;
    last_page: number;
    filter: string;
};
export type WorkDesk = Pick<
    Workspace,
    'organization' | 'me' | 'members' | 'portfolio'
> & {
    personal?: PersonalPage;
    google_calendar_available?: boolean;
    assigned_total?: number;
    assigned_page?: number;
    assigned_last_page?: number;
};
export type WorkPanel = WorkDesk & { today: string };

export type DashboardProps = {
    today: string;
    week: { day: string; count: number }[];
    notes: { id: number; content: JSONContent; created: string }[];
} & (
    | { view: 'overview'; overview: Workspace | null }
    | { view: 'mine'; overview: WorkDesk | null }
    | { view: 'notebook'; overview: null }
);

/** Everything a dashboard panel needs; mirrors the prototype's PanelProps. */
export type Panel = Workspace & { today: string };

export const shift = (date: string, n: number) =>
    new Date(Date.parse(date + 'T00:00Z') + 86400000 * n)
        .toISOString()
        .slice(0, 10);

export const ratio = (x: number, n: number) =>
    n ? Math.round((x / n) * 100) : 0;

export const points = (tasks: Task[]) =>
    tasks.reduce((n, x) => n + x.points, 0);

export const initials = (name: string) =>
    name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => p[0])
        .join('')
        .toUpperCase();

export const formatDay = (formatter: Formatter, date: string | null) =>
    date ? formatter.dateShort(date) : 'No date';

/** Workspace URL of a module screen, e.g. work(slug, 'delivery', 'board'). */
export const work = (
    slug: string,
    module: string,
    view?: string,
    query: Record<string, string | number> = {},
) => {
    const params = new URLSearchParams(
        Object.entries({ ...(view ? { view } : {}), ...query }).map(
            ([k, v]) => [k, String(v)],
        ),
    ).toString();

    return `/work/${slug}/${module}${params ? '?' + params : ''}`;
};
