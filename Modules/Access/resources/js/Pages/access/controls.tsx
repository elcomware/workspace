import { Head, Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    BadgeCheck,
    BookOpenCheck,
    CircleMinus,
    CircleOff,
    ClipboardCheck,
    Scale,
} from 'lucide-react';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Access/resources/css/controls-evidence.css';

type Evidence = {
    state: 'recorded' | 'missing' | 'unavailable';
    event: 'closed' | 'reopened' | 'reviewed' | 'approved' | null;
    occurredAt: string | null;
};

type Props = {
    evidence: Record<'period' | 'jurisdiction' | 'approval', Evidence>;
    sourceLinks: Record<'period' | 'jurisdiction', string | null>;
};

export default function Controls({ evidence, sourceLinks }: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const title = t('Controls & evidence');
    const states = {
        recorded: t('Evidence recorded'),
        missing: t('No evidence recorded'),
        unavailable: t('Source unavailable'),
    };
    const status = {
        recorded: {
            icon: BadgeCheck,
            tone: 'tone-success',
            label: t('Recorded'),
        },
        missing: { icon: CircleMinus, tone: '', label: t('Not recorded') },
        unavailable: {
            icon: CircleOff,
            tone: 'tone-warning',
            label: t('Unavailable'),
        },
    } as const;
    const statusKeys = ['recorded', 'missing', 'unavailable'] as const;
    const events = {
        closed: t('Period closed'),
        reopened: t('Period reopened'),
        reviewed: t('Country rules reviewed'),
        approved: t('Approval step signed off by another member'),
    };
    const rows = [
        {
            kind: 'period',
            icon: BookOpenCheck,
            label: t('Finance period history'),
            detail: t(
                'Latest recorded period close or reopen in this organisation.',
            ),
            link: sourceLinks.period,
            linkLabel: t('Open finance periods'),
        },
        {
            kind: 'jurisdiction',
            icon: Scale,
            label: t('Country rules review'),
            detail: t(
                'Latest country rules review recorded by this organisation. It does not establish legal validity.',
            ),
            link: sourceLinks.jurisdiction,
            linkLabel: t('Open country rules'),
        },
        {
            kind: 'approval',
            icon: ClipboardCheck,
            label: t('Independent approval'),
            detail: t(
                'Latest recorded approved step that matches the assigned approver and a different requester.',
            ),
            link: null,
            linkLabel: '',
        },
    ] as const;

    return (
        <div className="ctl-register" data-workspace="governance">
            <Head title={title} />
            <header className="ctl-header">
                <span className="v-icon-tile">
                    <ClipboardCheck size={20} aria-hidden="true" />
                </span>
                <div>
                    <div className="ctl-title">
                        <h1 className="ws-overview-title">{title}</h1>
                        <HelpTip label={t('About this register')}>
                            {t(
                                'Recorded evidence is not a compliance assessment and does not show the current state of every record.',
                            )}
                        </HelpTip>
                    </div>
                    <p>{t('Read-only evidence for this organisation.')}</p>
                </div>
            </header>
            <ul className="ctl-status-strip" aria-label={t('Evidence sources')}>
                {statusKeys.map((state) => {
                    const { icon: Icon, tone, label } = status[state];
                    const count = Object.values(evidence).filter(
                        (source) => source.state === state,
                    ).length;
                    return (
                        <li key={state}>
                            <span
                                className={`v-icon-tile is-sm ${count ? tone : ''}`}
                            >
                                <Icon size={16} aria-hidden="true" />
                            </span>
                            <span className="ctl-status-label">{label}</span>
                            <strong>{formatter.number(count)}</strong>
                        </li>
                    );
                })}
            </ul>
            <div className="ctl-list">
                {rows.map(
                    ({ kind, icon: Icon, label, detail, link, linkLabel }) => {
                        const record = evidence[kind];
                        return (
                            <Panel key={kind} className="ctl-row">
                                <div className="ctl-summary">
                                    <span className="v-icon-tile is-sm">
                                        <Icon size={17} aria-hidden="true" />
                                    </span>
                                    <div>
                                        <div className="ctl-title">
                                            <h2>{label}</h2>
                                            <HelpTip
                                                label={label}
                                                ariaLabel={
                                                    t('Details') + ': ' + label
                                                }
                                            >
                                                {detail}
                                            </HelpTip>
                                        </div>
                                    </div>
                                </div>
                                <div className="ctl-receipt">
                                    <span
                                        className="ctl-state"
                                        data-state={record.state}
                                    >
                                        {states[record.state]}
                                    </span>
                                    {record.event && record.occurredAt && (
                                        <>
                                            <strong>
                                                {events[record.event]}
                                            </strong>
                                            <time dateTime={record.occurredAt}>
                                                {formatter.dateTime(
                                                    record.occurredAt,
                                                )}
                                            </time>
                                        </>
                                    )}
                                </div>
                                {link && (
                                    <Link
                                        href={link}
                                        className="v-button v-secondary v-size-sm ctl-link"
                                    >
                                        {linkLabel}
                                        <ArrowUpRight
                                            size={15}
                                            aria-hidden="true"
                                        />
                                    </Link>
                                )}
                            </Panel>
                        );
                    },
                )}
            </div>
        </div>
    );
}
