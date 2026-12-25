import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Portal/resources/css/commerce-buyer.css';

type Receipt = {
    reference: string;
    orderReference: string;
    invoiceReference: string;
    paidOn: string;
    seller: string;
    sellerAddress: string | null;
    orderedBy: string;
    titleEn: string;
    titleFr: string;
    currency: string;
    minorUnits: number;
    amount: string;
};

export default function CommerceReceipt({
    receipt,
    backUrl,
}: {
    receipt: Receipt;
    backUrl: string;
}) {
    const { t, locale } = useT();
    const f = useFormat();
    const amount = f.money(
        receipt.amount,
        receipt.currency,
        receipt.minorUnits,
    );
    return (
        <main className="buyer-receipt-workbench">
            <Head title={t('Payment receipt')} />
            <div className="buyer-receipt-toolbar">
                <Link href={backUrl} className="buyer-link">
                    <ArrowLeft size={16} />
                    {t('Back')}
                </Link>
                <Button onClick={() => window.print()}>
                    <Printer size={16} />
                    {t('Print or save PDF')}
                </Button>
            </div>
            <article className="buyer-receipt-paper">
                <header>
                    <ElcomwareLogo adaptive />
                    <div>
                        <h1>{t('Payment receipt')}</h1>
                        <strong>{receipt.reference}</strong>
                    </div>
                </header>
                <section className="buyer-receipt-address">
                    <div>
                        <small>{t('Seller')}</small>
                        <strong>{receipt.seller}</strong>
                        {receipt.sellerAddress && (
                            <span>{receipt.sellerAddress}</span>
                        )}
                    </div>
                    <div>
                        <small>{t('Ordered by')}</small>
                        <strong>{receipt.orderedBy}</strong>
                    </div>
                </section>
                <dl className="buyer-detail-list">
                    <div>
                        <dt>{t('Order reference')}</dt>
                        <dd>{receipt.orderReference}</dd>
                    </div>
                    <div>
                        <dt>{t('Invoice')}</dt>
                        <dd>{receipt.invoiceReference}</dd>
                    </div>
                    <div>
                        <dt>{t('Payment date')}</dt>
                        <dd>{f.date(receipt.paidOn)}</dd>
                    </div>
                    <div>
                        <dt>{t('Currency')}</dt>
                        <dd>{receipt.currency}</dd>
                    </div>
                </dl>
                <div className="buyer-receipt-item">
                    <strong>
                        {locale.startsWith('fr')
                            ? receipt.titleFr
                            : receipt.titleEn}
                    </strong>
                    <strong>{amount}</strong>
                </div>
                <div className="buyer-receipt-total">
                    <span>{t('Verified amount')}</span>
                    <strong>{amount}</strong>
                </div>
                <footer>
                    {t('The full payment has been independently verified.')} ·{' '}
                    {receipt.reference}
                </footer>
            </article>
        </main>
    );
}
