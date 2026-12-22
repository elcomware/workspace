import { SlackWebhookPanel } from '../../Components/SlackWebhookPanel';
import { GoogleDriveConnection } from '../../Components/GoogleDriveConnection';
import { GitHubCiPanel } from '../../Components/GitHubCiPanel';
import { HubSpotConnection } from '../../Components/HubSpotConnection';
import { ProviderMark } from '../../Components/ProviderMark';
import { Panel } from '@/components/v11/Panel';
import '../../../css/ecosystem.css';
import { useT } from '@/lib/i18n';
import { useFormat, type Formatter } from '@/lib/format';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    BadgeCheck,
    BarChart3,
    BriefcaseBusiness,
    CheckSquare,
    CircleDollarSign,
    CirclePlay,
    CodeXml,
    Database,
    FileText,
    FlaskConical,
    FolderOpen,
    GitBranch,
    Globe2,
    Handshake,
    Headphones,
    Kanban,
    Megaphone,
    MessageCircle,
    MessagesSquare,
    Network,
    PackageOpen,
    Plug,
    Radio,
    Route,
    Server,
    ShieldCheck,
    UsersRound,
    Waypoints,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import {
    DataTable,
    type DataColumn,
    type DataQuery,
    type DataServerState,
} from '@/components/v11/DataTable';
import { actionIcons } from '@/components/v11/actionIcons';
import { HelpTip } from '@/components/v11/HelpTip';
import { useView } from '@/hooks/use-view';
import { brandMark } from '@/lib/media-slots';

type ChannelState = {
    enabled: boolean;
    events: { id: number; at: string; body: string }[];
};

type Journey = {
    id: number;
    name: string;
    title: string;
    contact: string | null;
    source: string;
    stage: string;
    needs: string;
    owner: string | null;
    forecast: number;
    currency: string;
    expectedClose: string | null;
    proposal: {
        id: number;
        title: string;
        status: string;
        amount: number;
        currency: string;
        validUntil: string | null;
        items: string[];
    } | null;
    project: {
        id: number;
        name: string;
        status: string;
        phase: string | null;
        lead: string | null;
        tasksDone: number;
        tasksTotal: number;
        invoiced: number | null;
        received: number | null;
        openTickets: number;
    } | null;
};

type SyncLogRow = {
    id: number;
    provider: string;
    integration_name: string;
    topic: string;
    external_key: string;
    direction: string;
    attempts: number;
    status: string;
    error_code: string;
    created_at: string;
};

type Props = {
    organization: { id: number; name: string; slug: string };
    canManage: boolean;
    channels: Record<string, ChannelState>;
    syncLogTable?: {
        rows: SyncLogRow[];
        serverState: DataServerState;
    } | null;
    ecosystem: {
        published: number;
        sharedProjects: number;
        canReadFinance: boolean;
        journeys: Journey[];
    };
};

const providers = [
    {
        key: 'slack',
        name: 'Slack',
        Icon: MessagesSquare,
        trigger: 'New enquiry',
        destination: '#enquiries',
        summary: 'Notify the sales team that a new brief needs an owner.',
        example: 'New enquiry · EW-1042 is ready for discovery.',
    },
    {
        key: 'hubspot',
        name: 'HubSpot',
        Icon: Waypoints,
        trigger: 'New enquiry',
        destination: 'Contact pipeline',
        summary:
            'Prepare a CRM contact and deal from a new enquiry. The event log uses its reference to keep contact details private.',
        example: 'New contact and deal · EW-1042',
    },
    {
        key: 'asana',
        name: 'Asana',
        Icon: CheckSquare,
        trigger: 'Project created',
        destination: 'Delivery team',
        summary: 'Prepare a kickoff task when a proposal becomes a project.',
        example: 'Schedule kickoff for project EW-206.',
    },
    {
        key: 'whatsapp',
        name: 'WhatsApp',
        Icon: MessageCircle,
        trigger: 'Team reply',
        destination: 'Client notification',
        summary: 'Prepare a notice when the team replies in the shared inbox.',
        example:
            'Your project team has replied. Open the client space to read the message.',
    },
    {
        key: 'github',
        name: 'GitHub',
        Icon: GitBranch,
        trigger: 'Task completed',
        destination: 'Project activity',
        summary: 'Prepare a completion update for a linked development task.',
        example: 'Task EW-28 moved to Done.',
    },
];

const shortDate = (formatter: Formatter, iso: string) => {
    return !Number.isFinite(Date.parse(iso)) ? '' : formatter.dateTime(iso);
};
const money = (
    formatter: Formatter,
    n: number,
    currency = formatter.currency,
) => formatter.money(n, currency);

function useParam(name: string): string {
    const { url } = usePage();
    const query = url.includes('?') ? url.slice(url.indexOf('?') + 1) : '';
    return new URLSearchParams(query).get(name) ?? '';
}

function Integrations({ organization, channels, canManage }: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const base = `/work/${organization.slug}/integrations`;
    const id = useParam('provider');
    const [busy, setBusy] = useState(false);
    const [limit, setLimit] = useState(6);
    const nativeProviders = [
        { key: 'slack', name: 'Slack', Icon: MessagesSquare },
        { key: 'google', name: 'Google Drive', Icon: Globe2 },
        { key: 'hubspot', name: 'HubSpot', Icon: Waypoints },
        { key: 'whatsapp', name: 'WhatsApp', Icon: MessageCircle },
        { key: 'github', name: 'GitHub', Icon: GitBranch },
        { key: 'ai', name: 'AI', Icon: CodeXml },
        { key: 'asana', name: 'Asana', Icon: CheckSquare },
    ];
    const nativeProvider =
        nativeProviders.find((item) => item.key === id) ?? nativeProviders[0];

    const provider = providers.find((item) => item.key === id) ?? providers[0];
    const state = (key: string) =>
        channels[key] ?? { enabled: false, events: [] };
    const enabled = state(provider.key).enabled;
    const events = state(provider.key).events;
    const change = (test: boolean) => {
        if (busy || (test && !enabled) || !canManage) return;
        router.post(
            `${base}/channels/${provider.key}/${test ? 'test' : 'toggle'}`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );
    };
    const go = (key: string) =>
        router.get(
            base,
            { provider: key },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    return (
        <div className="comm-connections">
            <div className="comm-shell native-provider-desk">
                <nav
                    className="comm-list comm-providers"
                    aria-label={t('External connections')}
                >
                    <h2>{t('External connections')}</h2>
                    {nativeProviders.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            className="comm-choice"
                            aria-current={
                                nativeProvider.key === item.key
                                    ? 'page'
                                    : undefined
                            }
                            onClick={() => go(item.key)}
                        >
                            <ProviderMark provider={item.key} />
                            <span className="comm-title">{item.name}</span>
                            {!['slack', 'google', 'hubspot', 'github'].includes(
                                item.key,
                            ) && (
                                <span className="comm-state">
                                    {t('Planned')}
                                </span>
                            )}
                        </button>
                    ))}
                </nav>
                {nativeProvider.key === 'slack' && canManage ? (
                    <SlackWebhookPanel key={base} base={base} />
                ) : nativeProvider.key === 'google' && canManage ? (
                    <GoogleDriveConnection
                        organizationSlug={organization.slug}
                        canManage={canManage}
                    />
                ) : nativeProvider.key === 'github' && canManage ? (
                    <GitHubCiPanel key={base} base={base} />
                ) : nativeProvider.key === 'hubspot' && canManage ? (
                    <HubSpotConnection
                        organizationSlug={organization.slug}
                        canManage={canManage}
                    />
                ) : (
                    <Panel
                        title={nativeProvider.name}
                        description={
                            ['slack', 'google', 'hubspot', 'github'].includes(
                                nativeProvider.key,
                            )
                                ? t(
                                      'Connection settings are managed by an administrator.',
                                  )
                                : t(
                                      'This provider is planned. No connection is available yet.',
                                  )
                        }
                    />
                )}
            </div>
            {canManage && (
                <details className="local-integration-previews">
                    <summary>{t('Local previews')}</summary>
                    <div className="comm-note">
                        <FlaskConical size={19} />
                        <p>
                            <strong>{t('Local previews.')}</strong>{' '}
                            {t(
                                'The previews below do not send messages or connect external accounts.',
                            )}
                        </p>
                    </div>
                    <div className="comm-shell">
                        <nav
                            className="comm-list comm-providers"
                            aria-label="Integration previews"
                        >
                            <h2>
                                Channels{' '}
                                <small>
                                    {
                                        providers.filter(
                                            (item) => state(item.key).enabled,
                                        ).length
                                    }{' '}
                                    of {providers.length} enabled
                                </small>
                            </h2>
                            {providers.map((item) => (
                                <button
                                    key={item.key}
                                    type="button"
                                    disabled={busy}
                                    aria-current={
                                        provider.key === item.key
                                            ? 'page'
                                            : undefined
                                    }
                                    className="comm-choice"
                                    onClick={() => {
                                        setLimit(6);
                                        go(item.key);
                                    }}
                                >
                                    <span
                                        className={
                                            'comm-symbol comm-' + item.key
                                        }
                                    >
                                        <item.Icon size={20} />
                                    </span>
                                    <span className="comm-title">
                                        {item.name}
                                        <small>{item.trigger}</small>
                                    </span>
                                    <span
                                        className={
                                            'comm-state ' +
                                            (state(item.key).enabled
                                                ? 'comm-on'
                                                : '')
                                        }
                                    >
                                        {state(item.key).enabled ? 'On' : 'Off'}
                                    </span>
                                </button>
                            ))}
                        </nav>
                        <section
                            className="comm-provider"
                            aria-label={provider.name + ' simulation'}
                        >
                            <div className="comm-row">
                                <div className="comm-row">
                                    <h2>
                                        <span
                                            className={
                                                'comm-symbol comm-' +
                                                provider.key
                                            }
                                        >
                                            <provider.Icon size={20} />
                                        </span>
                                        {provider.name}
                                    </h2>
                                    <HelpTip
                                        label={
                                            provider.name +
                                            ' simulation workflow'
                                        }
                                    >
                                        {provider.summary}
                                    </HelpTip>
                                </div>
                                <button
                                    role="switch"
                                    aria-label={provider.name + ' simulation'}
                                    aria-checked={enabled}
                                    disabled={busy || !canManage}
                                    className="comm-switch"
                                    onClick={() => change(false)}
                                >
                                    <span aria-hidden="true" />
                                    {enabled ? 'Enabled' : 'Disabled'}
                                </button>
                            </div>

                            <div
                                className="comm-flow"
                                aria-label="Integration workflow"
                            >
                                <div>
                                    <Activity size={17} />
                                    <small>Trigger</small>
                                    <b>{provider.trigger}</b>
                                </div>
                                <div>
                                    <Waypoints size={17} />
                                    <small>Transport</small>
                                    <b>Simulation</b>
                                </div>
                                <div>
                                    <Radio size={17} />
                                    <small>Destination</small>
                                    <b>{provider.destination}</b>
                                </div>
                            </div>
                            <div className="comm-example">
                                <div className="comm-context">
                                    <span>Event preview</span>
                                    <span>{provider.name}</span>
                                </div>
                                <p>{provider.example}</p>
                            </div>
                            <div className="comm-row">
                                <button
                                    className="comm-button comm-primary"
                                    disabled={!enabled || busy || !canManage}
                                    onClick={() => change(true)}
                                >
                                    <CirclePlay size={17} />
                                    Run test
                                </button>
                                <small>
                                    {enabled
                                        ? 'Test with a sample event.'
                                        : 'Enable the simulation to run a test.'}
                                </small>
                            </div>
                            <div className="comm-log">
                                <h3>Event history</h3>
                                {!events.length && (
                                    <p className="comm-muted">
                                        No {provider.name} events yet.
                                    </p>
                                )}
                                <ol aria-live="polite">
                                    {events.slice(0, limit).map((event) => (
                                        <li key={event.id}>
                                            <time dateTime={event.at}>
                                                {shortDate(formatter, event.at)}
                                            </time>
                                            <span>{event.body}</span>
                                        </li>
                                    ))}
                                </ol>
                                {events.length > limit && (
                                    <button
                                        className="comm-button"
                                        onClick={() => setLimit(limit + 6)}
                                    >
                                        Show earlier events
                                    </button>
                                )}
                            </div>
                        </section>
                    </div>
                </details>
            )}
        </div>
    );
}

const modules: [string, string, LucideIcon][] = [
    ['sales', 'CRM', Handshake],
    ['delivery', 'Projects', BriefcaseBusiness],
    ['delivery?view=board', 'Scrum', Kanban],
    ['/media', 'Documents', FolderOpen],
    ['finance', 'Finance', CircleDollarSign],
    ['support', 'Support', Headphones],
    ['marketing', 'Marketing', Megaphone],
    ['people?view=team', 'Team', UsersRound],
    ['reporting', 'Reporting', BarChart3],
];

function Connections({ split = false }: { split?: boolean }) {
    return (
        <div
            className={'eco-pipe' + (split ? ' eco-split' : '')}
            aria-hidden="true"
        >
            <span />
            <span />
            <span />
        </div>
    );
}

function Architecture({ organization, channels, ecosystem }: Props) {
    const work = (path: string) =>
        path.startsWith('/') ? path : `/work/${organization.slug}/${path}`;
    const active = ecosystem.sharedProjects;
    return (
        <div
            className="eco-map"
            aria-label="Proposed production architecture"
            role="group"
        >
            <div className="eco-pair">
                <section className="eco-panel">
                    <div className="eco-title">
                        <Globe2 />
                        <h3>Public website</h3>
                        <span>Laravel + Inertia</span>
                    </div>
                    <p>
                        Services, portfolio, articles and enquiries in multiple
                        languages.
                    </p>
                    <div className="eco-links">
                        <a href="/en">English site</a>
                        <a href="/fr" lang="fr">
                            Site français
                        </a>
                        <Link href={work('publishing')}>
                            CMS · {ecosystem.published} published
                        </Link>
                    </div>
                </section>
                <section className="eco-panel">
                    <div className="eco-title">
                        <ShieldCheck />
                        <h3>Client portal</h3>
                        <span>Scoped external access</span>
                    </div>
                    <p>
                        Project progress, messages, approvals, deliverables and
                        support.
                    </p>
                    <div className="eco-links">
                        <Link href={work('portal')}>Portal preview</Link>
                        <Link href={work('delivery')}>
                            {active}{' '}
                            {active === 1
                                ? 'shared project'
                                : 'shared projects'}
                        </Link>
                        <Link href={work('communications')}>Inbox</Link>
                    </div>
                </section>
            </div>
            <Connections />
            <section className="eco-panel eco-core">
                <div className="eco-title">
                    <img src={brandMark()} alt="" />
                    <h3>Business operations platform</h3>
                    <span>Laravel / Inertia / React</span>
                </div>
                <div className="eco-modules">
                    {modules
                        .filter(
                            ([key]) =>
                                key !== 'finance' || ecosystem.canReadFinance,
                        )
                        .map(([key, name, Icon]) => (
                            <Link href={work(key)} key={name}>
                                <Icon />
                                {name}
                            </Link>
                        ))}
                </div>
            </section>
            <Connections split />
            <div className="eco-pair">
                <section className="eco-panel">
                    <div className="eco-title">
                        <Server />
                        <h3>Data &amp; files</h3>
                        <span>Production storage</span>
                    </div>
                    <div className="eco-storage">
                        <div>
                            <Database />
                            PostgreSQL<small>Business records</small>
                        </div>
                        <div>
                            <PackageOpen />
                            Object storage<small>Files &amp; versions</small>
                        </div>
                    </div>
                </section>
                <section className="eco-panel">
                    <div className="eco-title">
                        <Plug />
                        <h3>Integration layer</h3>
                        <span>Simulated</span>
                    </div>
                    <div className="eco-providers">
                        {[
                            'hubspot',
                            'slack',
                            'asana',
                            'whatsapp',
                            'github',
                        ].map((key) => {
                            const name =
                                providers.find((p) => p.key === key)?.name ??
                                key;
                            const enabled = channels[key]?.enabled;
                            return (
                                <Link
                                    href={work('integrations?provider=' + key)}
                                    key={key}
                                    title={'Open ' + name + ' simulation'}
                                >
                                    {name}
                                    <small
                                        className={enabled ? 'eco-live' : ''}
                                    >
                                        {enabled ? 'Test on' : 'Off'}
                                    </small>
                                </Link>
                            );
                        })}
                    </div>
                </section>
            </div>
            <div className="eco-caption">
                <CodeXml />
                <div>
                    <strong>Production architecture</strong> · Open a module to
                    work in it. This workspace runs on Laravel, Inertia and
                    React with PostgreSQL. Client access and provider
                    connections are simulated.
                </div>
            </div>
        </div>
    );
}

type Stage = {
    name: string;
    icon: LucideIcon;
    status: string;
    title: string;
    body: string;
    facts: [string, string][];
    links: [string, string][];
};

function JourneyView({ organization, ecosystem }: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const work = (path: string) => `/work/${organization.slug}/${path}`;
    const leads = ecosystem.journeys;
    const [choice, setChoice] = useState(() => {
        try {
            return Number(sessionStorage.getItem('ew-journey-lead')) || 0;
        } catch {
            return 0;
        }
    });
    const [index, setIndex] = useState(() => {
        try {
            const step = Number(sessionStorage.getItem('ew-journey-stage'));
            return Number.isInteger(step) && step >= 0 && step < 7 ? step : 0;
        } catch {
            return 0;
        }
    });
    const lead =
        leads.find((l) => l.id === choice) ||
        leads.find((l) => l.project) ||
        leads[0];
    if (!lead)
        return (
            <div className="eco-panel">
                <h3>No enquiries yet</h3>
                <div className="eco-links">
                    <a href="/en/contact">Submit a test brief</a>
                    <Link href={work('sales')}>Open CRM</Link>
                </div>
            </div>
        );
    const project = lead.project;
    const quote = lead.proposal;
    const crm: [string, string] = [work('sales'), 'Open CRM record'];
    const job: [string, string] = project
        ? [work('delivery'), 'Open project']
        : crm;
    const next: [string, string] = quote
        ? [work('sales?view=proposals'), 'View proposal']
        : crm;
    const projectLink = project ? job : next;
    const owner = lead.owner ?? 'Unassigned';
    const outstanding = project
        ? Math.max(0, (project.invoiced ?? 0) - (project.received ?? 0))
        : 0;
    const stages: Stage[] = [
        {
            name: 'Enquiry',
            icon: Globe2,
            status: lead.source,
            title: lead.name,
            body: lead.needs,
            facts: [
                ['Contact', lead.contact ?? '—'],
                ['Source', lead.source],
                ['Timeframe', lead.expectedClose ?? 'To confirm'],
            ],
            links: [crm, ['/en/contact', 'Try a new brief']],
        },
        {
            name: 'Discovery',
            icon: Handshake,
            status: lead.stage,
            title:
                lead.stage === 'Won'
                    ? 'Brief won'
                    : lead.stage === 'Lost'
                      ? 'Closed enquiry'
                      : 'Qualify the brief',
            body:
                lead.title ||
                'Assign an owner, clarify priorities and set a date for the next conversation.',
            facts: [
                ['Owner', owner],
                ['Opportunity', lead.title],
                [
                    'Budget',
                    lead.forecast
                        ? money(formatter, lead.forecast, lead.currency)
                        : 'To confirm',
                ],
            ],
            links: [[work('communications'), 'Open conversation'], crm],
        },
        {
            name: 'Proposal',
            icon: FileText,
            status: quote?.status || (project ? 'No record' : 'Pending'),
            title: quote?.title || 'Scope and price',
            body:
                quote?.items.join(' · ') ||
                (project
                    ? 'This project has no saved proposal. Its brief is available in the CRM.'
                    : 'Create a proposal from the enquiry. Acceptance creates a project with its first delivery tasks.'),
            facts: quote
                ? [
                      ['Status', quote.status],
                      [
                          'Amount',
                          money(formatter, quote.amount, quote.currency),
                      ],
                      ['Valid until', quote.validUntil || 'Open'],
                  ]
                : [
                      ['Opportunity', lead.stage],
                      ['Owner', owner],
                  ],
            links: quote
                ? [next, project ? job : crm]
                : [crm, [work('sales?view=proposals'), 'All proposals']],
        },
        {
            name: 'Delivery',
            icon: Kanban,
            status: project?.phase || project?.status || 'Awaiting project',
            title: project?.name || 'Plan delivery',
            body: project
                ? 'Plan a sprint, assign work and track it through review.'
                : 'An accepted proposal creates the project. Plan a sprint, assign work and track it through review.',
            facts: project
                ? [
                      ['Project lead', project.lead ?? 'Unassigned'],
                      ['Status', project.status],
                      [
                          'Tasks done',
                          project.tasksDone + ' / ' + project.tasksTotal,
                      ],
                  ]
                : [],
            links: project
                ? [[work('delivery?view=board'), 'Open sprint board'], job]
                : [next],
        },
        {
            name: 'Review',
            icon: BadgeCheck,
            status: project ? 'Portal open' : 'Private',
            title: 'Share a deliverable',
            body: project
                ? 'Add a version to the project and share it for client review.'
                : 'Enable client access on the project to share selected versions for comments and approval.',
            facts: [['Project', project?.name ?? '—']],
            links: project
                ? [[work('portal'), 'Preview client portal'], job]
                : [projectLink],
        },
        {
            name: 'Finance',
            icon: CircleDollarSign,
            status: ecosystem.canReadFinance
                ? project?.invoiced
                    ? 'Invoiced'
                    : 'No invoices'
                : t('Finance access required'),
            title: t('Invoices and payments'),
            body: ecosystem.canReadFinance
                ? 'Issue an invoice for agreed work. The client can see issued invoices and the team can record payment in Finance.'
                : t('Finance details are restricted.'),
            facts: ecosystem.canReadFinance
                ? [
                      ['Invoiced', money(formatter, project?.invoiced ?? 0)],
                      ['Outstanding', money(formatter, outstanding)],
                      ['Paid', money(formatter, project?.received ?? 0)],
                  ]
                : [],
            links: ecosystem.canReadFinance
                ? [[work('finance'), 'Open finance'], projectLink]
                : [projectLink],
        },
        {
            name: 'Support',
            icon: Headphones,
            status: project?.openTickets
                ? project.openTickets + ' open'
                : 'No requests',
            title: 'After handover',
            body: 'Clients can send support requests from the portal. Assign each ticket, respond and mark it resolved in the team queue.',
            facts: [['Open tickets', String(project?.openTickets ?? 0)]],
            links: [
                [work('support'), 'Open support'],
                project
                    ? [work('portal'), 'Preview client portal']
                    : projectLink,
            ],
        },
    ];
    function showStep(step: number, leadId = lead.id) {
        setChoice(leadId);
        setIndex(step);
        try {
            sessionStorage.setItem('ew-journey-lead', String(leadId));
            sessionStorage.setItem('ew-journey-stage', String(step));
        } catch {
            /* In-memory navigation still works with storage disabled. */
        }
    }
    const item = stages[index];
    return (
        <div className="eco-journey eco-panel">
            <div className="eco-title">
                <Route />
                <h3>Follow an enquiry</h3>
                <select
                    aria-label="Choose an enquiry"
                    value={lead.id}
                    onChange={(e) => showStep(0, Number(e.target.value))}
                >
                    {leads.map((l) => (
                        <option key={l.id} value={l.id}>
                            {l.name} · {l.stage}
                        </option>
                    ))}
                </select>
            </div>
            <div className="eco-path">
                <nav aria-label="Journey stages">
                    {stages.map(({ name, icon: Icon, status }, i) => (
                        <button
                            key={name}
                            aria-current={index === i ? 'step' : undefined}
                            onClick={() => showStep(i)}
                        >
                            <Icon />
                            <span>{name}</span>
                            <small>{status}</small>
                        </button>
                    ))}
                </nav>
                <div className="eco-focus" aria-live="polite">
                    <span className="eco-kicker">
                        {lead.name} · {item.name}
                    </span>
                    <h3>{item.title}</h3>
                    <p>{item.body}</p>
                    {item.facts.length > 0 && (
                        <dl>
                            {item.facts.map(([k, v]) => (
                                <div key={k}>
                                    <dt>{k}</dt>
                                    <dd>{v}</dd>
                                </div>
                            ))}
                        </dl>
                    )}
                    <div className="eco-links">
                        {item.links.map(([href, name]) =>
                            href.startsWith('/work/') ? (
                                <Link key={href + name} href={href}>
                                    {name}
                                </Link>
                            ) : (
                                <a key={href + name} href={href}>
                                    {name}
                                </a>
                            ),
                        )}
                    </div>
                    <div className="eco-advance">
                        <button
                            disabled={!index}
                            onClick={() => showStep(index - 1)}
                        >
                            Previous
                        </button>
                        <span>
                            {index + 1} / {stages.length}
                        </span>
                        <button
                            onClick={() =>
                                showStep((index + 1) % stages.length)
                            }
                        >
                            {index + 1 === stages.length
                                ? 'Start again'
                                : 'Next stage'}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

function Ecosystem(props: Props) {
    const journey = useParam('tab') === 'journey';
    const base = `/work/${props.organization.slug}/integrations?view=ecosystem`;
    return (
        <div className="eco">
            <header>
                <h2>One connected business ecosystem</h2>
                <nav aria-label="Ecosystem views">
                    <Link
                        aria-current={!journey ? 'page' : undefined}
                        href={base}
                        preserveScroll
                    >
                        <Network />
                        System map
                    </Link>
                    <Link
                        aria-current={journey ? 'page' : undefined}
                        href={base + '&tab=journey'}
                        preserveScroll
                    >
                        <Activity />
                        Client journey
                    </Link>
                </nav>
            </header>
            {journey ? <JourneyView {...props} /> : <Architecture {...props} />}
        </div>
    );
}

function SyncLog(props: Props) {
    const formatter = useFormat();
    const base = `/work/${props.organization.slug}/integrations`;
    const table = props.syncLogTable;
    if (!table) return null;

    const queryLog = (q: DataQuery) => {
        router.get(
            base,
            {
                view: 'log',
                page: q.page,
                per_page: q.perPage,
                ...(q.search ? { search: q.search } : {}),
                ...(q.sort ? { sort: q.sort.key, dir: q.sort.dir } : {}),
                ...(Object.keys(q.filters).length
                    ? { filters: q.filters }
                    : {}),
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const columns: DataColumn<SyncLogRow>[] = [
        {
            key: 'provider',
            label: 'Provider',
            filter: true,
            value: (r) => r.provider,
        },
        {
            key: 'topic',
            label: 'Topic',
            value: (r) => r.topic,
        },
        {
            key: 'direction',
            label: 'Direction',
            filter: true,
            value: (r) => r.direction,
        },
        {
            key: 'status',
            label: 'Status',
            filter: true,
            value: (r) => r.status,
        },
        {
            key: 'external_key',
            label: 'Reference',
            sortable: false,
            value: (r) => r.external_key,
        },
        {
            key: 'attempts',
            label: 'Attempts',
            align: 'right',
            value: (r) => r.attempts,
        },
        {
            key: 'created_at',
            label: 'Recorded',
            value: (r) => r.created_at,
            render: (r) =>
                r.created_at ? formatter.dateTime(r.created_at) : '—',
        },
    ];

    return (
        <DataTable<SyncLogRow>
            id="integrations-sync-log"
            title="Sync event log"
            rows={table.rows}
            columns={columns}
            serverState={table.serverState}
            onQueryChange={queryLog}
            empty="No sync events recorded yet."
            actions={(row) =>
                props.canManage && providers.some((p) => p.key === row.provider)
                    ? [
                          {
                              label: 'Run local preview',
                              icon: actionIcons.start,
                              run: () =>
                                  router.post(
                                      `${base}/channels/${row.provider}/test`,
                                      {},
                                      {
                                          preserveScroll: true,
                                          preserveState: true,
                                      },
                                  ),
                          },
                      ]
                    : []
            }
        />
    );
}

export default function IntegrationsIndex(props: Props) {
    const { t } = useT();
    const [view, setView] = useView(
        ['integrations', 'log', 'ecosystem'] as const,
        'integrations',
    );
    const ecosystem = view === 'ecosystem';
    return (
        <>
            <Head
                title={
                    ecosystem
                        ? 'Ecosystem'
                        : view === 'log'
                          ? 'Sync event log'
                          : 'Integrations'
                }
            />
            {ecosystem ? (
                <Ecosystem {...props} />
            ) : (
                <div className="comm-root">
                    <div
                        className="suite-tabs ws-view-strip"
                        role="tablist"
                        aria-label={t('Integration views')}
                        style={{ marginBottom: '0.75rem' }}
                    >
                        <button
                            type="button"
                            role="tab"
                            aria-selected={view === 'integrations'}
                            aria-current={
                                view === 'integrations' ? 'page' : undefined
                            }
                            onClick={() => setView('integrations')}
                        >
                            <Plug size={15} />
                            {t('Connections')}
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={view === 'log'}
                            aria-current={view === 'log' ? 'page' : undefined}
                            onClick={() => setView('log')}
                        >
                            <Activity size={15} />
                            {t('Sync log')}
                        </button>
                    </div>
                    {view === 'log' ? (
                        <SyncLog {...props} />
                    ) : (
                        <Integrations {...props} />
                    )}
                </div>
            )}
        </>
    );
}
