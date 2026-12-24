import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import '@Modules/Finance/resources/css/books.css';

type Props = {
    organization: string;
    entity: { id: number; name: string };
    today: string;
    bucket: 'upcoming' | 'overdue';
    page: number;
    exactAmounts: boolean;
    rows: {
        id: string;
        reference: string;
        due: string;
        currency: string;
        amount: string | null;
    }[];
    hasNext: boolean;
    pageLimit: boolean;
};

export default function ReceivablesDue({
    organization,
    entity,
    today,
    bucket,
    page,
    exactAmounts,
    rows,
    hasNext,
    pageLimit,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const finance = `/work/${organization}/finance`;
    const href = (view: Props['bucket'], number = 1) =>
        `${finance}/receivables-due?entity=${entity.id}&bucket=${view}&page=${number}`;
    const label = t('Receivables due');

    return (
        <div className="finance-root fw-page">
            <Head title={label} />
            <Link
                href={`${finance}?entity=${entity.id}&section=banking`}
                className="v-button v-secondary v-size-sm"
            >
                <ArrowLeft size={15} aria-hidden="true" />
                {t('Bank and cash')}
            </Link>
            <Panel
                title={
                    <>
                        {label}{' '}
                        <HelpTip
                            label={t('About receivables due')}
                            ariaLabel={t('About receivables due')}
                        >
                            {t(
                                'This register uses recorded invoice due dates. It does not predict when money will arrive, include amounts owed to suppliers, or change the posted cash position.',
                            )}
                        </HelpTip>
                    </>
                }
                description={t(':entity · Today, :date', {
                    entity: entity.name,
                    date: f.date(today),
                })}
            >
                <nav aria-label={t('Due date view')}>
                    {(['upcoming', 'overdue'] as const).map((view) => (
                        <Link
                            key={view}
                            href={href(view)}
                            aria-current={bucket === view ? 'page' : undefined}
                            className={`v-button v-size-sm ${bucket === view ? 'v-primary' : 'v-secondary'}`}
                            preserveScroll
                        >
                            {t(
                                view === 'upcoming'
                                    ? 'Due today or later'
                                    : 'Overdue',
                            )}
                        </Link>
                    ))}
                </nav>
                {!exactAmounts && (
                    <p className="fw-empty">
                        {t(
                            'Exact amounts are unavailable in this environment.',
                        )}
                    </p>
                )}
                {rows.length ? (
                    <ul className="fw-list" aria-label={label}>
                        {rows.map((row) => (
                            <li key={row.id}>
                                <div>
                                    <strong>{row.reference}</strong>
                                    <small>
                                        {t('Due :date', {
                                            date: f.date(row.due),
                                        })}
                                    </small>
                                </div>
                                <span className="fw-num">
                                    {row.amount !== null
                                        ? `${f.decimal(row.amount)} ${row.currency}`
                                        : t('Amount unavailable')}
                                </span>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="fw-empty">
                        {t('No issued receivables in this view.')}
                    </p>
                )}
                {(page > 1 || hasNext) && (
                    <nav aria-label={t('Pagination')}>
                        {page > 1 && (
                            <Link
                                href={href(bucket, page - 1)}
                                className="v-button v-secondary v-size-sm"
                            >
                                {t('Previous')}
                            </Link>
                        )}
                        {hasNext && (
                            <Link
                                href={href(bucket, page + 1)}
                                className="v-button v-secondary v-size-sm"
                            >
                                {t('Next')}
                            </Link>
                        )}
                    </nav>
                )}
                {pageLimit && (
                    <p className="fw-empty">{t('Display limit reached.')}</p>
                )}
            </Panel>
        </div>
    );
}
