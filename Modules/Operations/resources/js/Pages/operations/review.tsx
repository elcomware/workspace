import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, ClipboardCheck, XCircle } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Operations/resources/css/procurement.css';
import '@Modules/Operations/resources/css/procurement-review.css';

type Props = {
    order: {
        id: number;
        reference: string;
        vendor: string;
        currency: string;
        orderedOn: string;
        total: string | null;
        lines: { description: string; quantity: string; unitPrice: string }[];
    };
    state: { status: string; canDecide: boolean };
    backUrl: string;
    decisionUrl: string;
};

const conciseDecimal = (value: string) =>
    value.includes('.') ? value.replace(/0+$/, '').replace(/\.$/, '') : value;

export default function ProcurementReview({
    order,
    state,
    backUrl,
    decisionUrl,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const form = useForm<{ decision: 'approved' | 'rejected'; reason: string }>(
        { decision: 'approved', reason: '' },
    );
    const decide = (decision: 'approved' | 'rejected') => {
        form.transform((data) => ({ ...data, decision }));
        form.post(decisionUrl, { preserveScroll: true });
    };
    return (
        <>
            <Head title={t('Purchase order review')} />
            <div className="op procurement-overview procurement-review">
                <header className="procurement-head">
                    <div>
                        <span className="v-icon-tile">
                            <ClipboardCheck size={22} aria-hidden="true" />
                        </span>
                        <h1>{t('Purchase order review')}</h1>
                        <HelpTip label={t('Purchase order review')}>
                            {t(
                                'The decision records approval only. It does not pay or post the order.',
                            )}
                        </HelpTip>
                    </div>
                    <Link className="op-link" href={backUrl}>
                        <ArrowLeft size={16} aria-hidden="true" />
                        {t('Back to procurement')}
                    </Link>
                </header>
                <div className="procurement-review-grid">
                    <section className="op-panel">
                        <header>
                            <h2>{order.reference}</h2>
                            <span
                                className={`op-tag ${state.status === 'approved' ? 'op-good' : state.status === 'rejected' ? '' : 'op-warm'}`}
                            >
                                {t(
                                    state.status === 'approved'
                                        ? 'Approved'
                                        : state.status === 'rejected'
                                          ? 'Rejected'
                                          : 'Pending',
                                )}
                            </span>
                        </header>
                        <p className="procurement-review-context">
                            {order.vendor} · {f.date(order.orderedOn)} ·{' '}
                            {order.currency}
                        </p>
                        {order.lines.map((line, index) => (
                            <div className="op-row" key={index}>
                                <strong>{line.description}</strong>
                                <span>
                                    {f.decimal(conciseDecimal(line.quantity))} ×{' '}
                                    {f.decimal(conciseDecimal(line.unitPrice))}{' '}
                                    {order.currency}
                                </span>
                            </div>
                        ))}
                        <div className="op-row procurement-review-total">
                            <strong>{t('Order total')}</strong>
                            <strong>
                                {order.total === null
                                    ? t('Value unavailable')
                                    : `${f.decimal(conciseDecimal(order.total))} ${order.currency}`}
                            </strong>
                        </div>
                    </section>
                    {state.canDecide && (
                        <section className="op-panel procurement-review-decision">
                            <header>
                                <h2>{t('Review decision')}</h2>
                            </header>
                            <div className="procurement-review-form">
                                <label>
                                    {t('Reason (optional)')}
                                    <textarea
                                        value={form.data.reason}
                                        maxLength={500}
                                        onChange={(e) =>
                                            form.setData(
                                                'reason',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                {form.errors.decision && (
                                    <p role="alert">{form.errors.decision}</p>
                                )}
                                <div className="op-actions">
                                    <Button
                                        disabled={form.processing}
                                        variant="primary"
                                        onClick={() => decide('approved')}
                                    >
                                        <CheckCircle2
                                            size={16}
                                            aria-hidden="true"
                                        />
                                        {t('Approve')}
                                    </Button>
                                    <Button
                                        disabled={form.processing}
                                        onClick={() => decide('rejected')}
                                    >
                                        <XCircle size={16} aria-hidden="true" />
                                        {t('Reject')}
                                    </Button>
                                </div>
                            </div>
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}
