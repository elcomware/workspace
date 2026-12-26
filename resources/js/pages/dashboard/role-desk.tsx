import { useFormat, type Formatter } from '@/lib/format';
import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    BriefcaseBusiness,
    Building2,
    CalendarClock,
    Captions,
    ChartGantt,
    ChartNoAxesCombined,
    CircleCheck,
    CircleDashed,
    Contact,
    ContactRound,
    FileText,
    FolderOpen,
    Handshake,
    Inbox,
    Kanban,
    Languages,
    Layers3,
    LifeBuoy,
    ListChecks,
    ListTree,
    Megaphone,
    Network,
    Newspaper,
    NotebookPen,
    PanelsTopLeft,
    Plug,
    ReceiptText,
    Save,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Tags,
    Target,
    UsersRound,
    Wallet,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { HelpTip } from '@/components/design-system/HelpTip';
import { DashboardGrid } from './layout';
import { moveTask } from './task-editor';
import {
    type Panel,
    type WorkPanel,
    type Task,
    type Tally,
    work,
} from './types';

/** Role profiles of the prototype (scripts/roles.mjs). */
const profiles: Record<string, { title: string; summary: string }> = {
    'Executive Director': {
        title: 'Executive overview',
        summary:
            'Manage the full workspace, approve commercial terms and assign team access.',
    },
    'Marketing Officer': {
        title: 'Publishing and campaigns',
        summary:
            'Manage the website, menus, languages and campaigns. The revenue team sets prices.',
    },
    'Technology Officer': {
        title: 'Technology delivery',
        summary:
            'Manage delivery, review files, resolve support requests and test integrations.',
    },
    'Operations Officer': {
        title: 'Delivery and support',
        summary:
            'Plan sprints, assign work, manage shared documents and handle client requests.',
    },
    'Revenue Officer': {
        title: 'Revenue and proposals',
        summary:
            'Manage pricing, sales, proposals, invoices and reports. Project progress is read-only.',
    },
    'Sales Officer': {
        title: 'Sales and enquiries',
        summary:
            'Manage clients and proposals, then hand accepted work to delivery. Project progress is read-only.',
    },
    'Finance Officer': {
        title: 'Finance desk',
        summary:
            'Review approved work, reconcile payments and authorise payroll vouchers.',
    },
    'People Officer': {
        title: 'People and culture',
        summary:
            'Manage hiring, employment records, payroll preparation and review cycles.',
    },
    'Strategy Officer': {
        title: 'Strategy and impact',
        summary:
            'Set annual targets and review results by service and business unit.',
    },
    'Communications Officer': {
        title: 'Communications desk',
        summary:
            'Maintain letterheads, publish resources and prepare campaigns.',
    },
    Employee: {
        title: 'Employee workspace',
        summary:
            'Review your work, leave, personal objectives and approved payslips.',
    },
    Volunteer: {
        title: 'My assignments',
        summary:
            'Only tasks assigned to you appear here. Update their status or tell the team what is blocking you.',
    },
};

type Shortcut = {
    key: string;
    label: string;
    icon: LucideIcon;
    href: string;
    permission: string | null;
};

/** The workspace navigation, each entry with the permission that opens it (null: every member). */
function shortcuts(slug: string): Shortcut[] {
    const w = (module: string, view?: string) => work(slug, module, view);

    return [
        {
            key: 'ecosystem',
            label: 'Ecosystem',
            icon: Network,
            href: w('integrations', 'ecosystem'),
            permission: 'integrations.manage',
        },
        {
            key: 'inbox',
            label: 'Inbox',
            icon: Inbox,
            href: w('communications'),
            permission: 'communications.conversations.view',
        },
        {
            key: 'strategy',
            label: 'Strategy',
            icon: Target,
            href: w('strategy'),
            permission: null,
        },
        {
            key: 'units',
            label: 'Business units',
            icon: Building2,
            href: w('access', 'units'),
            permission: null,
        },
        {
            key: 'crm',
            label: 'Sales pipeline',
            icon: Kanban,
            href: w('sales'),
            permission: 'sales.pipeline.view',
        },
        {
            key: 'contacts',
            label: 'Contacts',
            icon: ContactRound,
            href: w('sales', 'contacts'),
            permission: 'sales.contacts.view',
        },
        {
            key: 'proposals',
            label: 'Proposals',
            icon: FileText,
            href: w('sales', 'proposals'),
            permission: 'sales.proposals.view',
        },
        {
            key: 'projects',
            label: 'Projects',
            icon: Layers3,
            href: w('delivery'),
            permission: 'delivery.manage',
        },
        {
            key: 'board',
            label: 'Sprint board',
            icon: PanelsTopLeft,
            href: w('delivery', 'board'),
            permission: 'delivery.manage',
        },
        {
            key: 'control',
            label: 'Project controls',
            icon: ChartGantt,
            href: w('delivery', 'control'),
            permission: 'delivery.manage',
        },
        {
            key: 'documents',
            label: 'Documents',
            icon: FolderOpen,
            href: '/media',
            permission: 'documents.entries.view',
        },
        {
            key: 'support',
            label: 'Support',
            icon: LifeBuoy,
            href: w('support'),
            permission: 'support.manage',
        },
        {
            key: 'portal',
            label: 'Client portal',
            icon: Handshake,
            href: w('portal'),
            permission: 'portal.manage',
        },
        {
            key: 'finance',
            label: 'Finance',
            icon: ReceiptText,
            href: w('finance'),
            permission: 'finance.manage',
        },
        {
            key: 'procurement',
            label: 'Procurement',
            icon: ShoppingCart,
            href: w('operations'),
            permission: 'operations.manage',
        },
        {
            key: 'reports',
            label: 'Reporting',
            icon: ChartNoAxesCombined,
            href: w('reporting'),
            permission: 'reporting.manage',
        },
        {
            key: 'marketing',
            label: 'Marketing',
            icon: Megaphone,
            href: w('marketing'),
            permission: 'marketing.manage',
        },
        {
            key: 'people',
            label: 'People & hiring',
            icon: Contact,
            href: w('people'),
            permission: null,
        },
        {
            key: 'team',
            label: 'Team',
            icon: UsersRound,
            href: w('people', 'team'),
            permission: 'teams.manage',
        },
        {
            key: 'payroll',
            label: 'Payroll & slips',
            icon: Wallet,
            href: w('payroll'),
            permission: null,
        },
        {
            key: 'reviews',
            label: 'Performance',
            icon: NotebookPen,
            href: w('performance'),
            permission: null,
        },
        {
            key: 'careers',
            label: 'Careers',
            icon: BriefcaseBusiness,
            href: w('people', 'careers'),
            permission: null,
        },
        {
            key: 'studio',
            label: 'Document studio',
            icon: Captions,
            href: w('documents'),
            permission: 'documents.entries.view',
        },
        {
            key: 'cms',
            label: 'Website CMS',
            icon: Newspaper,
            href: w('publishing'),
            permission: 'publishing.manage',
        },
        {
            key: 'pages',
            label: 'Page builder',
            icon: BookOpen,
            href: w('publishing', 'pages'),
            permission: 'publishing.manage',
        },
        {
            key: 'menus',
            label: 'Menu builder',
            icon: ListTree,
            href: w('publishing', 'menus'),
            permission: 'publishing.manage',
        },
        {
            key: 'locales',
            label: 'Locale builder',
            icon: Languages,
            href: w('publishing', 'locales'),
            permission: 'publishing.manage',
        },
        {
            key: 'offers',
            label: 'Offers & pricing',
            icon: Tags,
            href: w('catalogue'),
            permission: 'catalogue.manage',
        },
        {
            key: 'integrations',
            label: 'Integrations',
            icon: Plug,
            href: w('integrations'),
            permission: 'integrations.manage',
        },
        {
            key: 'settings',
            label: 'Settings',
            icon: Settings,
            href: w('access'),
            permission: 'access.manage',
        },
    ];
}

const formatDate = (formatter: Formatter, iso: string | null) =>
    iso && Number.isFinite(Date.parse(iso))
        ? formatter.dateShort(iso)
        : 'No date';

function Assignment({ panel, task }: { panel: WorkPanel; task: Task }) {
    const formatter = useFormat();
    const [busy, setBusy] = useState(false);
    const [status, setStatus] = useState<string>(task.status);
    const [reason, setReason] = useState('');
    const [error, setError] = useState('');
    const changed = task.status !== status;
    const lanes = new Set(
        panel.portfolio.projects
            .find((p) => p.id === task.projectId)
            ?.lanes.map((l) => l.status),
    );

    async function save(e: React.FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (!changed || busy) return;
        setBusy(true);
        setError('');
        const result = await moveTask(panel, task, status);
        if (result !== true)
            setError(
                typeof result === 'string'
                    ? result
                    : 'We could not save the update.',
            );
        setBusy(false);
    }

    return (
        <article className="ra-task">
            <header>
                {task.status === 'Done' ? (
                    <CircleCheck size={19} />
                ) : (
                    <CircleDashed size={19} />
                )}
                <div>
                    <h3>{task.title}</h3>
                    <small>
                        {[
                            task.sprint,
                            task.priority + ' priority',
                            task.points + ' pts',
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </small>
                </div>
                <span>
                    <CalendarClock size={15} />
                    {formatDate(formatter, task.due)}
                </span>
            </header>
            {task.description && <p>{task.description}</p>}
            <form onSubmit={save}>
                <label>
                    Task status
                    <select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                    >
                        {[
                            'Backlog',
                            'To do',
                            'In progress',
                            'Review',
                            'Done',
                        ].map((x) => (
                            <option
                                key={x}
                                disabled={
                                    x !== task.status &&
                                    !lanes.has(x as Task['status'])
                                }
                            >
                                {x}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Blocker
                    <input
                        value={reason}
                        placeholder="What do you need?"
                        onChange={(e) => setReason(e.target.value)}
                        maxLength={500}
                    />
                </label>
                <button className="ws-action" disabled={!changed || busy}>
                    <Save size={15} />
                    {busy ? 'Saving…' : 'Save update'}
                </button>
            </form>
            {error && (
                <p className="dl-error" role="alert">
                    {error}
                </p>
            )}
        </article>
    );
}

// Staff outside delivery may update the status of their own assignments.
// They never open the general edit or reassignment dialog.
export function Assignments({
    panel,
    focus,
}: {
    panel: WorkPanel;
    focus?: number;
}) {
    const mine = panel.portfolio.tasks
        .filter(
            (t) =>
                panel.me.memberId !== null &&
                t.assigneeMemberId === panel.me.memberId,
        )
        .sort(
            (a, b) =>
                Number(a.status === 'Done') - Number(b.status === 'Done') ||
                (a.due ?? '').localeCompare(b.due ?? ''),
        );
    const [showDone, setShowDone] = useState(
        Boolean(focus) || mine.every((t) => t.status === 'Done'),
    );
    const visible = mine.filter((t) =>
        focus ? t.id === focus : showDone || t.status !== 'Done',
    );

    return (
        <section className="ra-panel">
            <header>
                <h2>Assigned to me</h2>
                {focus ? (
                    <Link href="/dashboard?view=mine">
                        All assignments <ArrowRight size={15} />
                    </Link>
                ) : (
                    <label>
                        <input
                            type="checkbox"
                            checked={showDone}
                            onChange={() => setShowDone(!showDone)}
                        />{' '}
                        Show completed
                    </label>
                )}
            </header>
            {visible.map((t) => (
                <Assignment key={t.id + t.status} panel={panel} task={t} />
            ))}
            {!visible.length && (
                <p>
                    {focus
                        ? 'This assignment is unavailable.'
                        : mine.length
                          ? 'All assigned tasks are complete.'
                          : 'You have no assigned work yet.'}
                </p>
            )}
        </section>
    );
}

/** Overview for members without director-level access (prototype RoleDesk). */
export function RoleDesk(panel: Panel) {
    const { me, desk, pipeline, portfolio, organization } = panel;
    const info = profiles[me.role] ?? profiles.Volunteer;
    const has = (permission: string | null) =>
        permission === null || me.permissions.includes(permission);
    const links = shortcuts(organization.slug);
    const icon = (key: string) =>
        links.find((l) => l.key === key)?.icon ?? ListChecks;
    const summaries: {
        key: string;
        label: string;
        tally: Tally;
        href: string;
        icon: LucideIcon;
    }[] = [];
    const measure = (
        key: string,
        permission: string | null,
        label: string,
        tally: Tally,
        href: string,
    ) => {
        if (has(permission) && summaries.length < 4)
            summaries.push({ key, label, tally, href, icon: icon(key) });
    };
    const w = (module: string, view?: string) =>
        work(organization.slug, module, view);

    if (me.role === 'People Officer') {
        measure(
            'people',
            'people.manage',
            'Applications in review',
            desk.applications,
            w('people', 'hiring'),
        );
        measure(
            'people',
            'people.manage',
            'Active onboarding',
            desk.onboarding,
            w('people', 'onboarding'),
        );
        measure(
            'people',
            'people.manage',
            'Leave requests',
            desk.leave,
            w('people', 'leave'),
        );
    }
    if (me.role === 'Finance Officer') {
        measure(
            'payroll',
            'approvals.decide',
            'Awaiting approval',
            desk.approvals,
            w('payroll'),
        );
    }
    measure(
        'finance',
        'finance.manage',
        'Open invoices',
        desk.invoices,
        w('finance'),
    );
    measure(
        'crm',
        'sales.pipeline.view',
        'Open enquiries',
        pipeline.openLeads,
        w('sales'),
    );
    measure(
        'proposals',
        'sales.proposals.view',
        'Pending decisions',
        pipeline.proposalsAwaitingDecision,
        w('sales', 'proposals'),
    );
    measure(
        'inbox',
        'communications.conversations.view',
        'Unread messages',
        desk.unread,
        w('communications'),
    );
    measure(
        'marketing',
        'marketing.manage',
        'Active campaigns',
        desk.campaigns,
        w('marketing'),
    );
    const projects = portfolio.projects;
    measure(
        'board',
        'delivery.manage',
        'Active projects',
        {
            count: projects.filter((p) => p.phase !== 'Complete').length,
            total: projects.length,
        },
        w('delivery'),
    );
    measure(
        'support',
        'support.manage',
        'Open requests',
        desk.support,
        w('support'),
    );
    const mine = portfolio.tasks.filter(
        (t) => me.memberId !== null && t.assigneeMemberId === me.memberId,
    );
    if (summaries.length < 4)
        summaries.push({
            key: 'mine',
            label: 'My open tasks',
            tally: {
                count: mine.filter((t) => t.status !== 'Done').length,
                total: mine.length,
            },
            href: '/dashboard?view=mine',
            icon: ListChecks,
        });
    const available = links.filter((l) => has(l.permission));

    return (
        <div className="db-root ra-root">
            <div className="db-row db-title">
                <div>
                    <div className="ra-identity">
                        <ShieldCheck size={16} />
                        {me.role}
                    </div>
                    <h1>{info.title}</h1>
                </div>
                {!!available.length && (
                    <div className="db-actions">
                        <Link href="/dashboard?view=mine">
                            <ListChecks size={16} /> My work
                        </Link>
                    </div>
                )}
            </div>
            <div className="db-totals">
                {summaries.map(({ key, label, tally, href, icon: Icon }) => (
                    <Link
                        key={key + label}
                        href={href}
                        className="db-box"
                        title={tally.count + ' of ' + tally.total}
                    >
                        <span>
                            {label}
                            <Icon size={16} />
                        </span>
                        <strong>
                            {tally.count} <small>/ {tally.total}</small>
                        </strong>
                        <span className="db-meter">
                            <span
                                style={{
                                    width: tally.total
                                        ? (tally.count / tally.total) * 100 +
                                          '%'
                                        : '0%',
                                }}
                            />
                        </span>
                    </Link>
                ))}
            </div>
            <DashboardGrid
                panel={panel}
                work={<Assignments panel={panel} />}
                insight={
                    <section className="ra-panel ra-access">
                        <div className="db-caption">
                            <h2>My access</h2>
                            <HelpTip label="About this role">
                                {info.summary}
                            </HelpTip>
                        </div>
                        <div className="ra-links">
                            {available.map(
                                ({ key, label, icon: Icon, href }) => (
                                    <Link href={href} key={key}>
                                        <Icon size={16} />
                                        {label}
                                        <ArrowRight size={14} />
                                    </Link>
                                ),
                            )}
                        </div>
                    </section>
                }
            />
        </div>
    );
}
