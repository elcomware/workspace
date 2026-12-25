import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    ShoppingBag,
    Package,
} from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import { Panel } from '@/components/design-system/Panel';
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
type Props = {
    orders: Order[];
    page: number;
    hasMore: boolean;
    acceptedReference: string | null;
    catalogueUrl: string;
};
const kinds: Record<string, string> = {
    software: 'Software download',
    template: 'Digital template',
    premium: 'Premium access',
    generation: 'Document generation',
};

export default function CommerceOrders({
    orders,
    page,
    hasMore,
    acceptedReference,
    catalogueUrl,
}: Props) {
    const { t, locale } = useT();
    const f = useFormat();
    const fr = locale.startsWith('fr');
    return (
        <ClientShell
            title={t('My orders')}
            projects={[]}
            commerceOrdersUrl="/portal/commerce/orders"
        >
            <div className="buyer-orders">
                {acceptedReference && (
                    <Panel className="buyer-order-confirmation">
                        <CheckCircle2 size={28} />
                        <div>
                            <h2>{t('Order accepted')}</h2>
                            <p>
                                {acceptedReference} ·{' '}
                                {t('No payment was processed.')}
                            </p>
                        </div>
                    </Panel>
                )}
                <Panel
                    title={
                        <>
                            <ShoppingBag size={19} /> {t('My orders')}
                        </>
                    }
                    actions={
                        <a className="buyer-link" href={catalogueUrl}>
                            {t('Browse catalogue')} <ArrowRight size={15} />
                        </a>
                    }
                >
                    {orders.length === 0 ? (
                        <div className="buyer-empty">
                            <Package size={34} />
                            <h3>{t('No accepted orders')}</h3>
                            <p>
                                {t(
                                    'Your accepted digital orders will appear here.',
                                )}
                            </p>
                        </div>
                    ) : (
                        <ul className="buyer-order-list">
                            {orders.map((order) => (
                                <li key={order.reference}>
                                    <div className="buyer-order-product">
                                        <span className="v-icon-tile">
                                            <Package size={20} />
                                        </span>
                                        <div>
                                            <strong>
                                                {fr
                                                    ? order.titleFr
                                                    : order.titleEn}
                                            </strong>
                                            <small>
                                                {order.reference} ·{' '}
                                                {t(
                                                    kinds[order.fulfilment] ??
                                                        'Digital product',
                                                )}
                                            </small>
                                        </div>
                                    </div>
                                    <div>
                                        <small>{t('Accepted on')}</small>
                                        <strong>
                                            {f.date(order.acceptedOn)}
                                        </strong>
                                    </div>
                                    <div>
                                        <small>{t('Total')}</small>
                                        <strong>
                                            {f.money(
                                                order.total,
                                                order.currency,
                                                order.minorUnits,
                                            )}
                                        </strong>
                                    </div>
                                    <div className="buyer-order-state">
                                        <span>
                                            <CheckCircle2 size={16} />
                                            {t('Accepted')}
                                        </span>
                                        <Link
                                            className="buyer-link"
                                            href={
                                                '/portal/commerce/orders/' +
                                                encodeURIComponent(
                                                    order.reference,
                                                ) +
                                                '/payment' +
                                                (page > 1
                                                    ? '?page=' + page
                                                    : '')
                                            }
                                        >
                                            {t('View payment status')}{' '}
                                            <ArrowRight size={14} />
                                        </Link>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    {(page > 1 || hasMore) && (
                        <div className="buyer-pagination">
                            {page > 1 && (
                                <Link
                                    href={
                                        '/portal/commerce/orders?page=' +
                                        (page - 1)
                                    }
                                >
                                    <ArrowLeft size={16} /> {t('Previous')}
                                </Link>
                            )}
                            <span>
                                {t('Page')} {f.number(page)}
                            </span>
                            {hasMore && (
                                <Link
                                    href={
                                        '/portal/commerce/orders?page=' +
                                        (page + 1)
                                    }
                                >
                                    {t('Next')} <ArrowRight size={16} />
                                </Link>
                            )}
                        </div>
                    )}
                </Panel>
            </div>
        </ClientShell>
    );
}
