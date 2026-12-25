import { TabList } from '@/components/design-system/TabList';
import { SlackWebhookPanel } from '../../Components/SlackWebhookPanel';
import { GoogleDriveConnection } from '../../Components/GoogleDriveConnection';
import { GitHubCiPanel } from '../../Components/GitHubCiPanel';
import { HubSpotConnection } from '../../Components/HubSpotConnection';
import { ProviderMark } from '../../Components/ProviderMark';
import { Panel } from '@/components/design-system/Panel';
import '@Modules/Integrations/resources/css/ecosystem.css';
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
    ContactRound,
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
    Layers,
    ExternalLink,
    Info,
    Plug,
    Radio,
    RefreshCw,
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
} from '@/components/design-system/DataTable';
import { actionIcons } from '@/components/design-system/actionIcons';
import { HelpTip } from '@/components/design-system/HelpTip';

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
    ecosystem?: EcosystemMap | EcosystemJourney;
};

type EcosystemMap = {
    published: number;
    activeProjects: number;
    canReadFinance: boolean;
};

type EcosystemJourney = {
    canReadFinance: boolean;
    journeys: Journey[];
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
                            <span className="comm-title">
                                {item.key === 'ai' ? t('AI') : item.name}
                            </span>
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
                        title={
                            nativeProvider.key === 'ai'
                                ? t('AI')
                                : nativeProvider.name
                        }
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
                            aria-label={t('Integration previews')}
                        >
                            <h2>
                                {t('Channels')}{' '}
                                <small>
                                    {t(':count of :total enabled', {
                                        count: providers.filter(
                                            (item) => state(item.key).enabled,
                                        ).length,
                                        total: providers.length,
                                    })}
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
                                        <small>{t(item.trigger)}</small>
                                    </span>
                                    <span
                                        className={
                                            'comm-state ' +
                                            (state(item.key).enabled
                                                ? 'comm-on'
                                                : '')
                                        }
                                    >
                                        {state(item.key).enabled
                                            ? t('On')
                                            : t('Off')}
                                    </span>
                                </button>
                            ))}
                        </nav>
                        <section
                            className="comm-provider"
                            aria-label={t(':provider simulation', {
                                provider: provider.name,
                            })}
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
                                        label={t(
                                            ':provider simulation workflow',
                                            { provider: provider.name },
                                        )}
                                    >
                                        {t(provider.summary)}
                                    </HelpTip>
                                </div>
                                <button
                                    role="switch"
                                    aria-label={t(':provider simulation', {
                                        provider: provider.name,
                                    })}
                                    aria-checked={enabled}
                                    disabled={busy || !canManage}
                                    className="comm-switch"
                                    onClick={() => change(false)}
                                >
                                    <span aria-hidden="true" />
                                    {enabled ? t('Enabled') : t('Disabled')}
                                </button>
                            </div>

                            <div
                                className="comm-flow"
                                aria-label={t('Integration workflow')}
                            >
                                <div>
                                    <Activity size={17} />
                                    <small>{t('Trigger')}</small>
                                    <b>{t(provider.trigger)}</b>
                                </div>
                                <div>
                                    <Waypoints size={17} />
                                    <small>{t('Transport')}</small>
                                    <b>{t('Simulation')}</b>
                                </div>
                                <div>
                                    <Radio size={17} />
                                    <small>{t('Destination')}</small>
                                    <b>
                                        {provider.destination.startsWith('#')
                                            ? provider.destination
                                            : t(provider.destination)}
                                    </b>
                                </div>
                            </div>
                            <div className="comm-example">
                                <div className="comm-context">
                                    <span>{t('Event preview')}</span>
                                    <span>{provider.name}</span>
                                </div>
                                <p>{t(provider.example)}</p>
                            </div>
                            <div className="comm-row">
                                <button
                                    className="comm-button comm-primary"
                                    disabled={!enabled || busy || !canManage}
                                    onClick={() => change(true)}
                                >
                                    <CirclePlay size={17} />
                                    {t('Run test')}
                                </button>
                                <small>
                                    {enabled
                                        ? t('Test with a sample event.')
                                        : t(
                                              'Enable the simulation to run a test.',
                                          )}
                                </small>
                            </div>
                            <div className="comm-log">
                                <h3>{t('Event history')}</h3>
                                {!events.length && (
                                    <p className="comm-muted">
                                        {t('No :provider events yet.', {
                                            provider: provider.name,
                                        })}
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
                                        {t('Show earlier events')}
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

const modules: [string, string, LucideIcon, string][] = [
    ['sales', 'CRM', ContactRound, 'sales'],
    ['delivery', 'Projects', FolderOpen, 'delivery'],
    ['delivery?view=board', 'Scrum', RefreshCw, 'delivery'],
    ['/media', 'Documents', FileText, 'publishing'],
    ['finance', 'Finance', CircleDollarSign, 'finance'],
    ['support', 'Support', Headphones, 'clients'],
    ['marketing', 'Marketing', Megaphone, 'marketing'],
    ['people?view=team', 'Team', UsersRound, 'people'],
    ['reporting', 'Reporting', BarChart3, 'direction'],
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

function MapHeading({
    icon: Icon,
    title,
    description,
}: {
    icon: LucideIcon;
    title: string;
    description?: string;
}) {
    return (
        <>
            <span className="v-icon-tile" aria-hidden="true">
                <Icon size={24} />
            </span>
            <span className="eco-heading-copy">
                <span>{title}</span>
                {description && <small>{description}</small>}
            </span>
        </>
    );
}

function Architecture({
    organization,
    channels,
    ecosystem,
}: Omit<Props, 'ecosystem'> & { ecosystem: EcosystemMap }) {
    const { t } = useT();
    const work = (path: string) =>
        path.startsWith('/') ? path : `/work/${organization.slug}/${path}`;
    const active = ecosystem.activeProjects;
    return (
        <div
            className="eco-map"
            aria-label={t('System architecture')}
            role="group"
        >
            <div className="eco-pair eco-entry">
                <Panel
                    className="eco-map-card"
                    data-workspace="publishing"
                    title={
                        <MapHeading
                            icon={Globe2}
                            title={t('Public website')}
                            description="Laravel + Inertia"
                        />
                    }
                    actions={
                        <HelpTip label={t('Public website')}>
                            {t(
                                'Services, portfolio, articles and enquiries in multiple languages.',
                            )}
                        </HelpTip>
                    }
                >
                    <div className="eco-map-links">
                        <a
                            className="v-button v-secondary v-size-md"
                            href="/en"
                        >
                            <Globe2 aria-hidden="true" />
                            {t('English site')}
                        </a>
                        <a
                            className="v-button v-secondary v-size-md"
                            href="/fr"
                            lang="fr"
                        >
                            <Globe2 aria-hidden="true" />
                            Site français
                        </a>
                        <Link
                            className="v-button v-secondary v-size-md"
                            href={work('publishing')}
                        >
                            <Layers aria-hidden="true" />
                            {t('CMS · :count published', {
                                count: ecosystem.published,
                            })}
                        </Link>
                    </div>
                </Panel>
                <Panel
                    className="eco-map-card"
                    data-workspace="delivery"
                    title={
                        <MapHeading
                            icon={ShieldCheck}
                            title={t('Client portal')}
                            description={t('Scoped external access')}
                        />
                    }
                    actions={
                        <HelpTip label={t('Client portal')}>
                            {t(
                                'Project progress, messages, approvals, deliverables and support.',
                            )}
                        </HelpTip>
                    }
                >
                    <div className="eco-map-links">
                        <Link
                            className="v-button v-secondary v-size-md"
                            href={work('portal')}
                        >
                            <ExternalLink aria-hidden="true" />
                            {t('Portal preview')}
                        </Link>
                        <Link
                            className="v-button v-secondary v-size-md"
                            href={work('delivery')}
                        >
                            <BriefcaseBusiness aria-hidden="true" />
                            {t(':count active', { count: active })}
                        </Link>
                        <Link
                            className="v-button v-secondary v-size-md"
                            href={work('communications')}
                        >
                            <MessagesSquare aria-hidden="true" />
                            {t('Inbox')}
                        </Link>
                    </div>
                </Panel>
            </div>
            <Connections />
            <Panel
                className="eco-map-card eco-core-card"
                data-workspace="operations"
                title={
                    <MapHeading
                        icon={Layers}
                        title={t('Business operations platform')}
                        description="Laravel / Inertia / React"
                    />
                }
            >
                <div className="eco-modules">
                    {modules
                        .filter(
                            ([key]) =>
                                key !== 'finance' || ecosystem.canReadFinance,
                        )
                        .map(([key, name, Icon, tone]) => (
                            <Link
                                className="v-button v-secondary v-size-md eco-module"
                                href={work(key)}
                                key={name}
                                data-workspace={tone}
                            >
                                <span
                                    className="v-icon-tile is-sm"
                                    aria-hidden="true"
                                >
                                    <Icon size={18} />
                                </span>
                                <span>{t(name)}</span>
                            </Link>
                        ))}
                </div>
            </Panel>
            <Connections split />
            <div className="eco-pair eco-foundation">
                <Panel
                    className="eco-map-card"
                    data-workspace="direction"
                    title={
                        <MapHeading icon={Server} title={t('Data & files')} />
                    }
                    actions={
                        <HelpTip label={t('Production storage')}>
                            {t(
                                'Production profile services are planned; deployment is not verified.',
                            )}
                        </HelpTip>
                    }
                >
                    <div className="eco-storage">
                        {(
                            [
                                [
                                    'PostgreSQL',
                                    'Business records',
                                    'postgresql',
                                    'publishing',
                                ],
                                [
                                    'Redis',
                                    'Cache & queue',
                                    'redis',
                                    'operations',
                                ],
                                [
                                    'File storage',
                                    'Files & versions',
                                    'files',
                                    'delivery',
                                ],
                                [
                                    'Object storage',
                                    'Optional',
                                    'objects',
                                    'direction',
                                ],
                            ] as const
                        ).map(([name, description, artwork, tone]) => (
                            <div key={name} data-workspace={tone}>
                                <span
                                    className="v-icon-tile"
                                    aria-hidden="true"
                                >
                                    <img
                                        src={`/brand/illustrations/storage/${artwork}.svg`}
                                        width={36}
                                        height={36}
                                        alt=""
                                    />
                                </span>
                                <span>
                                    {t(name)}
                                    <small>{t(description)}</small>
                                </span>
                            </div>
                        ))}
                    </div>
                </Panel>
                <Panel
                    className="eco-map-card"
                    data-workspace="delivery"
                    title={
                        <MapHeading
                            icon={Plug}
                            title={t('Integration layer')}
                        />
                    }
                    actions={
                        <span className="eco-preview-label">
                            {t('Local previews')}
                        </span>
                    }
                >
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
                                    className="v-button v-secondary v-size-md"
                                    href={work('integrations?provider=' + key)}
                                    key={key}
                                    title={t('Open :provider connection', {
                                        provider: name,
                                    })}
                                >
                                    <ProviderMark provider={key} />
                                    <strong>{name}</strong>
                                    <small
                                        className={enabled ? 'eco-live' : ''}
                                    >
                                        {enabled
                                            ? t('Preview on')
                                            : t('Preview off')}
                                    </small>
                                </Link>
                            );
                        })}
                    </div>
                </Panel>
            </div>
            <div className="eco-caption">
                <Info aria-hidden="true" />
                <div>
                    {t('Open a module to work in it.')}{' '}
                    {t(
                        'This workspace runs on Laravel, Inertia and React with PostgreSQL. Local previews do not send data to providers.',
                    )}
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

function JourneyView({
    organization,
    ecosystem,
}: Omit<Props, 'ecosystem'> & { ecosystem: EcosystemJourney }) {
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
                <h3>{t('No enquiries yet')}</h3>
                <div className="eco-links">
                    <a href="/en/contact">{t('Submit a test brief')}</a>
                    <Link href={work('sales')}>{t('Open CRM')}</Link>
                </div>
            </div>
        );
    const project = lead.project;
    const quote = lead.proposal;
    const crm: [string, string] = [work('sales'), t('Open CRM record')];
    const job: [string, string] = project
        ? [work('delivery'), t('Open project')]
        : crm;
    const next: [string, string] = quote
        ? [work('sales?view=proposals'), t('View proposal')]
        : crm;
    const projectLink = project ? job : next;
    const owner = lead.owner ?? t('Unassigned');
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
                [t('Contact'), lead.contact ?? '—'],
                [t('Source'), lead.source],
                [t('Timeframe'), lead.expectedClose ?? t('To confirm')],
            ],
            links: [crm, ['/en/contact', t('Try a new brief')]],
        },
        {
            name: 'Discovery',
            icon: Handshake,
            status: lead.stage,
            title:
                lead.stage === 'Won'
                    ? t('Brief won')
                    : lead.stage === 'Lost'
                      ? t('Closed enquiry')
                      : t('Qualify the brief'),
            body:
                lead.title ||
                t(
                    'Assign an owner, clarify priorities and set a date for the next conversation.',
                ),
            facts: [
                [t('Owner'), owner],
                [t('Opportunity'), lead.title],
                [
                    t('Budget'),
                    lead.forecast
                        ? money(formatter, lead.forecast, lead.currency)
                        : t('To confirm'),
                ],
            ],
            links: [[work('communications'), t('Open conversation')], crm],
        },
        {
            name: 'Proposal',
            icon: FileText,
            status: quote?.status || (project ? t('No record') : t('Pending')),
            title: quote?.title || t('Scope and price'),
            body:
                quote?.items.join(' · ') ||
                (project
                    ? t(
                          'This project has no saved proposal. Its brief is available in the CRM.',
                      )
                    : t(
                          'Create a proposal from the enquiry. Acceptance creates a project with its first delivery tasks.',
                      )),
            facts: quote
                ? [
                      [t('Status'), quote.status],
                      [
                          t('Amount'),
                          money(formatter, quote.amount, quote.currency),
                      ],
                      [t('Valid until'), quote.validUntil || t('Open status')],
                  ]
                : [
                      [t('Opportunity'), lead.stage],
                      [t('Owner'), owner],
                  ],
            links: quote
                ? [next, project ? job : crm]
                : [crm, [work('sales?view=proposals'), t('All proposals')]],
        },
        {
            name: 'Delivery',
            icon: Kanban,
            status: project?.phase || project?.status || t('Awaiting project'),
            title: project?.name || t('Plan delivery'),
            body: project
                ? t('Plan a sprint, assign work and track it through review.')
                : t(
                      'An accepted proposal creates the project. Plan a sprint, assign work and track it through review.',
                  ),
            facts: project
                ? [
                      [t('Project lead'), project.lead ?? t('Unassigned')],
                      [t('Status'), project.status],
                      [
                          t('Tasks done'),
                          project.tasksDone + ' / ' + project.tasksTotal,
                      ],
                  ]
                : [],
            links: project
                ? [[work('delivery?view=board'), t('Open sprint board')], job]
                : [next],
        },
        {
            name: 'Review',
            icon: BadgeCheck,
            status: project ? t('Portal open') : t('Private'),
            title: t('Share a deliverable'),
            body: project
                ? t(
                      'Add a version to the project and share it for client review.',
                  )
                : t(
                      'Enable client access on the project to share selected versions for comments and approval.',
                  ),
            facts: [[t('Project'), project?.name ?? '—']],
            links: project
                ? [[work('portal'), t('Preview client portal')], job]
                : [projectLink],
        },
        {
            name: 'Finance',
            icon: CircleDollarSign,
            status: ecosystem.canReadFinance
                ? project?.invoiced
                    ? t('Invoiced')
                    : t('No invoices')
                : t('Finance access required'),
            title: t('Invoices and payments'),
            body: ecosystem.canReadFinance
                ? t(
                      'Issue an invoice for agreed work. The client can see issued invoices and the team can record payment in Finance.',
                  )
                : t('Finance details are restricted.'),
            facts: ecosystem.canReadFinance
                ? [
                      [t('Invoiced'), money(formatter, project?.invoiced ?? 0)],
                      [t('Outstanding'), money(formatter, outstanding)],
                      [t('Paid'), money(formatter, project?.received ?? 0)],
                  ]
                : [],
            links: ecosystem.canReadFinance
                ? [[work('finance'), t('Open finance')], projectLink]
                : [projectLink],
        },
        {
            name: 'Support',
            icon: Headphones,
            status: project?.openTickets
                ? t(':count open', { count: project.openTickets })
                : t('No requests'),
            title: t('After handover'),
            body: t(
                'Clients can send support requests from the portal. Assign each ticket, respond and mark it resolved in the team queue.',
            ),
            facts: [[t('Open tickets'), String(project?.openTickets ?? 0)]],
            links: [
                [work('support'), t('Open support')],
                project
                    ? [work('portal'), t('Preview client portal')]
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
                <h3>{t('Follow an enquiry')}</h3>
                <select
                    aria-label={t('Choose an enquiry')}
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
                <nav aria-label={t('Journey stages')}>
                    {stages.map(({ name, icon: Icon, status }, i) => (
                        <button
                            key={name}
                            aria-current={index === i ? 'step' : undefined}
                            onClick={() => showStep(i)}
                        >
                            <Icon />
                            <span>{t(name)}</span>
                            <small>{status}</small>
                        </button>
                    ))}
                </nav>
                <div className="eco-focus" aria-live="polite">
                    <span className="eco-kicker">
                        {lead.name} · {t(item.name)}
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
                            {t('Previous')}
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
                                ? t('Start again')
                                : t('Next stage')}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

function Ecosystem(props: Props) {
    const { t } = useT();
    const journey = useParam('tab') === 'journey';
    const base = `/work/${props.organization.slug}/integrations?view=ecosystem`;
    const data = props.ecosystem;
    const active = journey ? 'journey' : 'map';
    return (
        <div className="eco" data-workspace="delivery">
            <h1 className="ws-overview-title">{t('Ecosystem')}</h1>
            <div className="ew-tab-frame eco-frame">
                <TabList
                    id="ecosystem-views"
                    label={t('Ecosystem views')}
                    items={[
                        {
                            id: 'map',
                            label: t('System map'),
                            icon: Network,
                            href: base,
                            panelId: 'ecosystem-panel',
                        },
                        {
                            id: 'journey',
                            label: t('Client journey'),
                            icon: Activity,
                            href: base + '&tab=journey',
                            panelId: 'ecosystem-panel',
                        },
                    ]}
                    value={active}
                    currentPage
                    attached
                />
                <div
                    id="ecosystem-panel"
                    role="tabpanel"
                    aria-labelledby={'ecosystem-views-tab-' + active}
                    className="ew-tab-panel"
                >
                    {data && 'journeys' in data && journey && (
                        <JourneyView {...props} ecosystem={data} />
                    )}
                    {data && 'published' in data && !journey && (
                        <Architecture {...props} ecosystem={data} />
                    )}
                </div>
            </div>
        </div>
    );
}

function SyncLog(props: Props) {
    const { t } = useT();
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

    const directionLabel = (value: string) => {
        if (value === 'inbound') return t('Inbound');
        if (value === 'outbound') return t('Outbound');
        return value;
    };
    const statusLabel = (value: string) => {
        if (value === 'pending') return t('Pending');
        if (value === 'delivered') return t('Delivered');
        if (value === 'failed') return t('Failed');
        if (value === 'retrying') return t('Retrying');
        if (value === 'quarantined') return t('Quarantined');
        if (value === 'superseded') return t('Superseded');
        return value;
    };
    const columns: DataColumn<SyncLogRow>[] = [
        {
            key: 'provider',
            label: t('Provider'),
            filter: true,
            value: (r) => r.provider,
        },
        {
            key: 'topic',
            label: t('Topic'),
            value: (r) => r.topic,
        },
        {
            key: 'direction',
            label: t('Direction'),
            filter: true,
            value: (r) => r.direction,
            facetLabel: directionLabel,
            render: (r) => directionLabel(r.direction),
        },
        {
            key: 'status',
            label: t('Status'),
            filter: true,
            value: (r) => r.status,
            facetLabel: statusLabel,
            render: (r) => statusLabel(r.status),
        },
        {
            key: 'external_key',
            label: t('Reference'),
            sortable: false,
            value: (r) => r.external_key,
        },
        {
            key: 'attempts',
            label: t('Attempts'),
            align: 'right',
            value: (r) => r.attempts,
        },
        {
            key: 'created_at',
            label: t('Recorded'),
            value: (r) => r.created_at,
            render: (r) =>
                r.created_at ? formatter.dateTime(r.created_at) : '—',
        },
    ];

    return (
        <DataTable<SyncLogRow>
            id="integrations-sync-log"
            title={t('Sync event log')}
            rows={table.rows}
            columns={columns}
            serverState={table.serverState}
            onQueryChange={queryLog}
            empty={t('No sync events recorded yet.')}
            actions={(row) =>
                props.canManage && providers.some((p) => p.key === row.provider)
                    ? [
                          {
                              label: t('Run local preview'),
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
    const selected = useParam('view');
    const view =
        selected === 'log' || selected === 'ecosystem'
            ? selected
            : 'integrations';
    const setView = (next: 'integrations' | 'log') =>
        router.get(
            `/work/${props.organization.slug}/integrations`,
            next === 'log' ? { view: 'log' } : {},
            { preserveScroll: true, replace: true },
        );
    const ecosystem = view === 'ecosystem';
    return (
        <>
            <Head
                title={
                    ecosystem
                        ? t('Ecosystem')
                        : view === 'log'
                          ? t('Sync event log')
                          : t('Integrations')
                }
            />
            {ecosystem ? (
                <Ecosystem {...props} />
            ) : (
                <div className="comm-root">
                    <TabList
                        id="integration-views"
                        className="suite-tabs ws-view-strip"
                        label={t('Integration views')}
                        items={[
                            {
                                id: 'integrations',
                                label: t('Connections'),
                                icon: Plug,
                            },
                            { id: 'log', label: t('Sync log'), icon: Activity },
                        ]}
                        value={view === 'log' ? 'log' : 'integrations'}
                        onChange={setView}
                        currentPage
                    />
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
