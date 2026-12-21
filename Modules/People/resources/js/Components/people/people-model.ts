import { type Formatter } from '@/lib/format';
import { router } from '@inertiajs/react';

export type Employee = {
    id: number;
    member_id: number | null;
    staff_no: string;
    name: string;
    role: string;
    position_id: number | null;
    unit_id: number | null;
    unit: string;
    team: string;
    branch: string;
    location: string;
    location_id: number;
    manager: number | null;
    hired_on: string;
};
export type Contract = {
    id: number;
    employee: number;
    category: string;
    starts: string;
    expires: string;
    base: number;
    currency: string;
    frequency: string;
    status: 'Signed' | 'Ended';
};
export type Stage = {
    id: number;
    name: string;
    criteria: { id: number; name: string }[];
};
export type Job = {
    id: number;
    position_id: number;
    title: string;
    unit: string;
    unit_id: number | null;
    location: string;
    location_id: number | null;
    description: string;
    closing: string;
    stages: Stage[];
    criteria: string[];
    status: 'Draft' | 'Published' | 'Closed';
};
export type Assessment = {
    id: number;
    stage: string;
    reviewer: string;
    at: string;
    notes: string;
    ratings: { criterion: string; score: number }[];
};
export type Candidate = {
    id: number;
    job: number;
    name: string;
    email: string;
    source: string;
    experience: string;
    portfolio: string;
    applied: string;
    stage: number;
    status: 'In review' | 'Offer' | 'Declined' | 'Hired' | 'Withdrawn';
    score: number;
    decision: string;
    message: string;
    salary: number;
    start: string;
    terms: string;
    employee: number | null;
    assessments: Assessment[];
};
export type OnboardingTask = {
    id: number;
    title: string;
    assignee: number;
    due: string;
    status: 'To do' | 'In progress' | 'Blocked' | 'Done';
    note: string;
    completedBy: number | null;
    completedOn: string;
};
export type OnboardingPlan = {
    id: number;
    employee: number;
    owner: number;
    starts: string;
    tasks: OnboardingTask[];
};
export type Absence = {
    id: number;
    employee: number;
    type: string;
    from: string;
    to: string;
    days: number;
    reason: string;
    status: 'Requested' | 'Approved' | 'Declined';
};
export type TeamTask = {
    id: number;
    title: string;
    projectId: number;
    project: string;
    points: number;
    status: string;
    due: string;
    assignee: number | null;
};
type Named = { id: number; name: string };

export type PeopleProps = {
    organization: { id: number; name: string; slug: string; currency: string };
    canManage: boolean;
    canAssignTasks: boolean;
    currentMemberId: number;
    currentEmployeeId: number | null;
    members: Named[];
    staff: Employee[];
    contracts: Contract[];
    positions: {
        id: number;
        title: string;
        grade: string;
        unit_id: number;
        unit: string;
    }[];
    units: Named[];
    locations: Named[];
    leaveTypes: Named[];
    jobs: Job[];
    candidates: Candidate[];
    onboarding: OnboardingPlan[];
    leave: Absence[];
    balances: { employee: number; year: number; days: number }[];
    tasks: TeamTask[];
};

export type PeopleView =
    | 'people'
    | 'organisation'
    | 'hiring'
    | 'roles'
    | 'onboarding'
    | 'leave'
    | 'team'
    | 'careers';
export const peopleViews = [
    'people',
    'organisation',
    'hiring',
    'roles',
    'onboarding',
    'leave',
    'team',
    'careers',
] as const;

export type Done = (ok: boolean, error: string) => void;
export type Ctx = PeopleProps & {
    base: string;
    org: string;
    hr: boolean;
    open: string;
    /** Navigate to a People view (or another workspace area) with an optional record. */
    go: (target: string, open?: string | number) => void;
    post: (path: string, data: Record<string, unknown>, done?: Done) => void;
    /** Employee name by employee id. */
    person: (id: number | null | undefined) => string;
    /** Member display name by membership id. */
    member: (id: number | null | undefined) => string;
};

export const visit = (url: string) =>
    router.visit(url, { preserveScroll: false });

export const firstError = (errors: Record<string, string>) =>
    Object.values(errors)[0] ?? 'Check the form and try again.';

export function makeCtx(props: PeopleProps, open: string): Ctx {
    const org = '/work/' + props.organization.slug;
    const base = org + '/people';
    const names = new Map(props.staff.map((e) => [e.id, e.name]));
    const members = new Map(props.members.map((m) => [m.id, m.name]));

    return {
        ...props,
        base,
        org,
        hr: props.canManage,
        open,
        go: (target, record) => {
            const outside: Record<string, string> = {
                payroll: org + '/payroll',
                reviews: org + '/performance',
                board: org + '/delivery?view=board',
                projects: org + '/delivery',
                settings: org + '/access',
            };
            const params = new URLSearchParams();
            if (outside[target]) {
                const url = outside[target];
                if (record !== undefined && record !== '')
                    return visit(
                        url +
                            (url.includes('?') ? '&' : '?') +
                            'open=' +
                            record,
                    );
                return visit(url);
            }
            if (target !== 'people') params.set('view', target);
            if (record !== undefined && record !== '')
                params.set('open', String(record));
            const search = params.toString();
            visit(base + (search ? '?' + search : ''));
        },
        post: (path, data, done) => {
            router.post(base + path, data as never, {
                preserveScroll: true,
                onSuccess: () => done?.(true, ''),
                onError: (errors) => done?.(false, firstError(errors)),
            });
        },
        person: (id) =>
            (id !== null && id !== undefined && names.get(id)) || 'Unassigned',
        member: (id) =>
            (id !== null && id !== undefined && members.get(id)) ||
            'Unassigned',
    };
}

export const today = () => new Date().toISOString().slice(0, 10);

export const money = (
    formatter: Formatter,
    n: number,
    currency = formatter.currency,
) => formatter.money(n, currency);

export function ancestry(staff: Employee[], person: number) {
    const seen = new Set<number>();
    let parent: number | null = person;
    while (parent !== null && !seen.has(parent)) {
        seen.add(parent);
        const id: number = parent;
        parent = staff.find((x) => x.id === id)?.manager ?? null;
    }
    return seen;
}

export function stageName(c: Candidate, j: Job) {
    return c.status !== 'In review'
        ? c.status
        : (j.stages[c.stage]?.name ?? 'Final review');
}

export const lines = (s: string) => [
    ...new Set(
        s
            .split('\n')
            .map((t) => t.trim())
            .filter(Boolean),
    ),
];
