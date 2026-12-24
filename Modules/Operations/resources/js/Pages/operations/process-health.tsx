import { Head, Link } from '@inertiajs/react';
import {
    BadgeCheck,
    CircleHelp,
    CircleX,
    ClipboardCheck,
    Clock3,
    ShoppingCart,
} from 'lucide-react';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Operations/resources/css/procurement.css';
import '@Modules/Operations/resources/css/process-health.css';

type Props = {
    procurementUrl: string;
    health: {
        counts: {
            pending: number;
            approved: number;
            rejected: number;
            unknown: number;
        };
        oldestPending: {
            id: number;
            reference: string;
            createdAt: string | null;
        }[];
    };
};

export default function ProcessHealth({ health, procurementUrl }: Props) {
    const { t } = useT();
    const f = useFormat();
    const metrics = [
        {
            key: 'pending',
            label: t('Pending'),
            icon: Clock3,
            tone: 'tone-warning',
        },
        {
            key: 'approved',
            label: t('Approved'),
            icon: BadgeCheck,
            tone: 'tone-success',
        },
        {
            key: 'rejected',
            label: t('Rejected'),
            icon: CircleX,
            tone: 'tone-danger',
        },
        {
            key: 'unknown',
            label: t('Unknown'),
            icon: CircleHelp,
            tone: 'tone-info',
        },
    ] as const;
    return (
        <>
            <Head title={t('Process health')} />
            <div className="op process-health" data-workspace="operations">
                <header className="procurement-head">
                    <div>
                        <span className="v-icon-tile">
                            <ClipboardCheck size={22} aria-hidden="true" />
                        </span>
                        <h1>{t('Process health')}</h1>
                        <HelpTip label={t('Process health')}>
                            {t(
                                'Approval status of purchase orders in this organisation. Unknown means the approval record cannot be read.',
                            )}
                        </HelpTip>
                    </div>
                    <Link
                        className="v-button v-secondary v-size-sm"
                        href={procurementUrl}
                    >
                        <ShoppingCart size={16} aria-hidden="true" />
                        {t('Open procurement')}
                    </Link>
                </header>
                <div className="process-health-content">
                    <section aria-label={t('Procurement approvals')}>
                        <div className="procurement-metrics">
                            {metrics.map(({ key, label, icon: Icon, tone }) => (
                                <div key={key} className="procurement-metric">
                                    <span
                                        className={`v-icon-tile is-sm ${health.counts[key] ? tone : ''}`}
                                    >
                                        <Icon size={17} aria-hidden="true" />
                                    </span>
                                    <div>
                                        <p>{label}</p>
                                        <strong>
                                            {f.number(health.counts[key])}
                                        </strong>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                    <section
                        className="op-panel"
                        aria-labelledby="pending-title"
                    >
                        <header>
                            <h2 id="pending-title">
                                {t('Oldest pending approvals')}
                            </h2>
                            <HelpTip label={t('Oldest pending approvals')}>
                                {t(
                                    'Up to twelve requests, ordered by when approval was opened.',
                                )}
                            </HelpTip>
                        </header>
                        {health.oldestPending.length ? (
                            <ul className="process-health-list">
                                {health.oldestPending.map((order) => (
                                    <li className="op-row" key={order.id}>
                                        <strong>{order.reference}</strong>
                                        <span>
                                            {f.dateTime(order.createdAt)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <div className="process-health-empty">
                                <span className="v-icon-tile is-sm">
                                    <ClipboardCheck
                                        size={16}
                                        aria-hidden="true"
                                    />
                                </span>
                                <p>{t('No pending purchase approvals.')}</p>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}
