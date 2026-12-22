import { Head, Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    BookOpenCheck,
    ClipboardCheck,
    Scale,
} from 'lucide-react';
import { HelpTip } from '@/components/v11/HelpTip';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '../../../css/controls-evidence.css';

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
        <div className="ctl-register" data-workspace="direction">
            <Head title={title} />
            <header className="ctl-header">
                <span className="v-icon-tile">
                    <ClipboardCheck size={20} aria-hidden="true" />
                </span>
                <div>
                    <div className="ctl-title">
                        <h1>{title}</h1>
                        <HelpTip label={t('About this register')}>
                            {t(
                                'Recorded evidence is not a compliance assessment and does not show the current state of every record.',
                            )}
                        </HelpTip>
                    </div>
                    <p>{t('Read-only evidence for this organisation.')}</p>
                </div>
            </header>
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
                                        <h2>{label}</h2>
                                        <p>{detail}</p>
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
