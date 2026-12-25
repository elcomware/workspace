import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowLeft,
    CheckCircle2,
    Clock3,
    Package,
    Wallet,
    ArrowRight,
    RefreshCw,
    GraduationCap,
    FileCheck,
} from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Portal/resources/css/commerce-buyer.css';

type Order = {
    reference: string;
    titleEn: string;
    titleFr: string;
    fulfilment: string;
    acceptedOn: string;
    currency: string;
    minorUnits: number;
    total: string;
};

type Payment = {
    state: string;
    verifiedReceived: string | null;
    remaining: string | null;
    startUrl: string | null;
    redirectUrl: string | null;
    refreshUrl: string | null;
};

const states: Record<string, { label: string; description: string }> = {
    confirmation_pending: {
        label: 'Payment status pending',
        description:
            'Check the current payment status. If confirmation remains unavailable, contact support.',
    },
    preparing: {
        label: 'Preparing payment',
        description:
            'Your secure payment page is being prepared. Check the status in a moment.',
    },
    ready: {
        label: 'Payment ready',
        description:
            'Continue to the secure payment page. The payment is not yet confirmed.',
    },
    unavailable: {
        label: 'Payment not available',
        description: 'Payment details are not available for this order yet.',
    },
    awaiting_payment: {
        label: 'Awaiting payment',
        description: 'Online payment is not available for this order yet.',
    },
    partial_payment: {
        label: 'Partially paid',
        description: 'Only the verified amount is shown below.',
    },
    under_review: {
        label: 'Payment under review',
        description: 'Payment confirmation is not currently available.',
    },
    verified_paid: {
        label: 'Payment verified',
        description: 'The full payment has been independently verified.',
    },
};

export default function CommercePayment({
    order,
    payment,
    ordersUrl,
    projects,
    training,
    receiptUrl,
}: {
    order: Order;
    payment: Payment;
    ordersUrl: string;
    projects: { url: string; name: string }[];
    training: {
        state: string;
        self: boolean;
        key: string;
        grantId: number | null;
    } | null;
    receiptUrl: string | null;
}) {
    const { t, locale } = useT();
    const f = useFormat();
    const [busy, setBusy] = useState(false);
    const state = states[payment.state] ?? states.unavailable;
    const action = payment.redirectUrl ?? payment.startUrl;
    const run = () => {
        if (!action || busy) return;
        setBusy(true);
        router.post(action, {}, { onFinish: () => setBusy(false) });
    };
    const money = (amount: string) =>
        f.money(amount, order.currency, order.minorUnits);
    const StatusIcon =
        payment.state === 'verified_paid' ? CheckCircle2 : Clock3;

    return (
        <ClientShell
            title={t('Payment status')}
            projects={projects}
            commerceOrdersUrl="/portal/commerce/orders"
        >
            <div className="buyer-orders buyer-payment-detail">
                <Link className="buyer-link" href={ordersUrl}>
                    <ArrowLeft size={16} /> {t('Back to my orders')}
                </Link>
                <div className="buyer-payment-grid">
                    <Panel
                        title={
                            <>
                                <Package size={18} /> {t('Accepted order')}
                            </>
                        }
                    >
                        <div className="buyer-payment-product">
                            <span className="v-icon-tile">
                                <Package size={24} />
                            </span>
                            <div>
                                <h2>
                                    {locale.startsWith('fr')
                                        ? order.titleFr
                                        : order.titleEn}
                                </h2>
                                <small>{order.reference}</small>
                            </div>
                        </div>
                        <dl className="buyer-detail-list">
                            <div>
                                <dt>{t('Accepted on')}</dt>
                                <dd>{f.date(order.acceptedOn)}</dd>
                            </div>
                            <div>
                                <dt>{t('Order amount')}</dt>
                                <dd>
                                    <strong>{money(order.total)}</strong>
                                </dd>
                            </div>
                        </dl>
                    </Panel>
                    <Panel
                        title={
                            <>
                                <Wallet size={18} /> {t('Payment status')}
                                <HelpTip label={t('About payment status')}>
                                    {t(
                                        'Payment status is confirmed by our records, not by the payment return page.',
                                    )}
                                </HelpTip>
                            </>
                        }
                    >
                        <div
                            className="buyer-payment-state"
                            data-verified={payment.state === 'verified_paid'}
                        >
                            <StatusIcon size={22} />
                            <div>
                                <h2>{t(state.label)}</h2>
                                <p>
                                    {t(
                                        payment.startUrl
                                            ? payment.remaining === null
                                                ? 'Start a secure payment request for this order.'
                                                : 'Start a secure payment request for the remaining balance.'
                                            : state.description,
                                    )}
                                </p>
                            </div>
                        </div>
                        {payment.verifiedReceived !== null &&
                            payment.remaining !== null && (
                                <dl className="buyer-detail-list">
                                    <div>
                                        <dt>{t('Verified amount')}</dt>
                                        <dd>
                                            {money(payment.verifiedReceived)}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{t('Remaining balance')}</dt>
                                        <dd>
                                            <strong>
                                                {money(payment.remaining)}
                                            </strong>
                                        </dd>
                                    </div>
                                </dl>
                            )}
                        <div className="buyer-payment-actions">
                            {action && (
                                <Button
                                    variant="primary"
                                    onClick={run}
                                    loading={busy}
                                >
                                    {t(
                                        payment.redirectUrl
                                            ? 'Continue to payment'
                                            : 'Start payment',
                                    )}{' '}
                                    <ArrowRight size={16} />
                                </Button>
                            )}
                            {receiptUrl && (
                                <Link href={receiptUrl} className="buyer-link">
                                    <FileCheck size={16} />
                                    {t('Payment receipt')}
                                </Link>
                            )}
                            <Button
                                variant="ghost"
                                disabled={busy}
                                onClick={() =>
                                    payment.refreshUrl
                                        ? router.post(payment.refreshUrl)
                                        : router.reload({
                                              only: [
                                                  'payment',
                                                  'training',
                                                  'receiptUrl',
                                              ],
                                          })
                                }
                            >
                                <RefreshCw size={16} /> {t('Refresh status')}
                            </Button>
                        </div>
                    </Panel>
                </div>
                {training && (
                    <Panel
                        title={
                            <>
                                <GraduationCap size={18} />
                                {t('Course access')}
                            </>
                        }
                    >
                        <div className="buyer-payment-actions">
                            <strong>
                                {t(
                                    (
                                        {
                                            claimed:
                                                'Your registration is approved.',
                                            paid: 'Paid · awaiting participant',
                                            held: 'Seat held',
                                            expired: 'Seat hold expired',
                                            review_required:
                                                'Payment requires allocation review',
                                            finance_review:
                                                'Referred to Finance',
                                            waitlisted: 'Waitlisted',
                                        } as Record<string, string>
                                    )[training.state] ?? 'Review required',
                                )}
                            </strong>
                            {training.grantId !== null && training.self ? (
                                <Link
                                    className="buyer-link"
                                    href={
                                        '/portal/learning/' + training.grantId
                                    }
                                >
                                    {t('Continue learning')}{' '}
                                    <ArrowRight size={16} />
                                </Link>
                            ) : (
                                <Link
                                    className="buyer-link"
                                    href={
                                        '/portal/learning/register/' +
                                        training.key
                                    }
                                >
                                    {t('Course registration')}{' '}
                                    <ArrowRight size={16} />
                                </Link>
                            )}
                        </div>
                    </Panel>
                )}
            </div>
        </ClientShell>
    );
}
