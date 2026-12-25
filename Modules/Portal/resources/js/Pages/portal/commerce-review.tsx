import { Head, router } from '@inertiajs/react';
import {
    ArrowLeft,
    BadgeCheck,
    FileCheck,
    Download,
    Clock3,
    Package,
    LockKeyhole,
    ShoppingBag,
} from 'lucide-react';
import { useState } from 'react';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import { ProductCover } from '@/pages/site/components/ProductCover';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { CheckboxField } from '@/components/design-system/Controls';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { siteImageSet, useMediaSlots } from '@/lib/media-slots';
import '@styles/site/catalogue.css';
import '@Modules/Portal/resources/css/commerce-buyer.css';

type Product = {
    titleEn: string;
    titleFr: string;
    scopeEn: string;
    scopeFr: string;
    termsEn: string;
    termsFr: string;
    termsVersion: string;
    fulfilment: string;
    seller: string;
    currency: string;
    minorUnits: number;
    net: string;
    tax: string;
    total: string;
    durationDays: number | null;
    accessWindow: {
        durationDays: number | null;
        nonExpiring: boolean;
        startBasis: string;
    };
    outputFormat: string | null;
    generationQuota: number | null;
    image: string | null;
    icon: string;
};
type Props = {
    reviewHandle: string;
    buyer: { name: string; email: string };
    product: Product;
    offerUrl: string;
    acceptUrl: string;
    ordersUrl: string;
};

const kindLabels: Record<string, string> = {
    software: 'Software download',
    template: 'Digital template',
    premium: 'Premium access',
    generation: 'Document generation',
};

export default function CommerceReview({
    reviewHandle,
    buyer,
    product,
    offerUrl,
    acceptUrl,
    ordersUrl,
}: Props) {
    const { t, locale } = useT();
    const f = useFormat();
    useMediaSlots();
    const hasCover =
        product.image !== null &&
        Boolean(siteImageSet(product.image, 640)?.src);
    const KindIcon =
        product.fulfilment === 'software'
            ? Download
            : product.fulfilment === 'premium'
              ? Clock3
              : product.fulfilment === 'generation'
                ? FileCheck
                : Package;
    const fr = locale.startsWith('fr');
    const [accepted, setAccepted] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const title = fr ? product.titleFr : product.titleEn;
    const money = (value: string) =>
        f.money(value, product.currency, product.minorUnits);
    async function accept() {
        if (!accepted || busy) return;
        setBusy(true);
        setError('');
        try {
            const cookie = document.cookie
                .split('; ')
                .find((value) => value.startsWith('XSRF-TOKEN='));
            const response = await fetch(acceptUrl, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
                body: JSON.stringify({ review: reviewHandle, accepted: true }),
            });
            if (!response.ok) throw new Error();
            const data: { next: string } = await response.json();
            if (!data.next.startsWith('/portal/commerce/orders'))
                throw new Error();
            router.visit(data.next);
        } catch {
            setError(
                t(
                    'This review is no longer available. Reload the offer to check its current terms.',
                ),
            );
            setBusy(false);
        }
    }
    return (
        <div className="buyer-checkout">
            <Head title={t('Review purchase terms')} />
            <header className="buyer-checkout-header">
                <a href={offerUrl} aria-label={t('Back to offer')}>
                    <ElcomwareLogo adaptive />
                </a>
                <a className="buyer-link" href={ordersUrl}>
                    <ShoppingBag size={17} /> {t('My orders')}
                </a>
            </header>
            <main className="buyer-checkout-content">
                <a className="buyer-link" href={offerUrl}>
                    <ArrowLeft size={16} /> {t('Back to offer')}
                </a>
                <div className="buyer-checkout-grid">
                    <section className="buyer-product">
                        <span className="buyer-kicker">
                            <span className="v-icon-tile is-sm">
                                <KindIcon size={17} aria-hidden />
                            </span>
                            {t(
                                kindLabels[product.fulfilment] ??
                                    'Digital product',
                            )}
                        </span>
                        <h1>{title}</h1>
                        <p className="buyer-product-scope">
                            {fr ? product.scopeFr : product.scopeEn}
                        </p>
                        {hasCover && (
                            <div className="buyer-product-cover">
                                <ProductCover
                                    image={product.image}
                                    icon={product.icon}
                                    priority
                                />
                            </div>
                        )}
                        <dl className="buyer-detail-list">
                            <div>
                                <dt>{t('Seller')}</dt>
                                <dd>{product.seller}</dd>
                            </div>
                            <div>
                                <dt>{t('Access duration')}</dt>
                                <dd>
                                    {product.accessWindow.nonExpiring
                                        ? t('No expiry')
                                        : `${f.number(product.accessWindow.durationDays)} ${t('Days')}`}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Access starts')}</dt>
                                <dd>{t('After verified payment')}</dd>
                            </div>
                            {product.outputFormat !== null && (
                                <div>
                                    <dt>{t('Output format')}</dt>
                                    <dd>{product.outputFormat}</dd>
                                </div>
                            )}
                            {product.generationQuota !== null && (
                                <div>
                                    <dt>{t('Generation limit')}</dt>
                                    <dd>{f.number(product.generationQuota)}</dd>
                                </div>
                            )}
                        </dl>
                    </section>
                    <Panel
                        className="buyer-summary"
                        title={
                            <>
                                <FileCheck size={21} /> {t('Order summary')}
                            </>
                        }
                    >
                        <div className="buyer-summary-line">
                            <span>{title}</span>
                            <strong>{money(product.net)}</strong>
                        </div>
                        <div className="buyer-summary-line">
                            <span>{t('Tax')}</span>
                            <span>{money(product.tax)}</span>
                        </div>
                        <div className="buyer-summary-total">
                            <span>{t('Total')}</span>
                            <strong>{money(product.total)}</strong>
                        </div>
                        <div className="buyer-identity">
                            <BadgeCheck size={20} />
                            <div>
                                <strong>{buyer.name}</strong>
                                <span>{buyer.email}</span>
                            </div>
                            <small>{t('Verified account')}</small>
                        </div>
                        <section
                            className="buyer-terms"
                            aria-labelledby="buyer-terms-title"
                        >
                            <div className="buyer-terms-heading">
                                <h2 id="buyer-terms-title">
                                    {t('Terms of purchase')}
                                </h2>
                                <small>{product.termsVersion}</small>
                            </div>
                            <p tabIndex={0}>
                                {fr ? product.termsFr : product.termsEn}
                            </p>
                        </section>
                        <CheckboxField
                            checked={accepted}
                            onChange={setAccepted}
                            label={t(
                                'I accept these purchase terms and the total shown.',
                            )}
                            disabled={busy}
                        />
                        <div className="buyer-payment-notice">
                            <LockKeyhole size={17} />
                            <span>
                                {t(
                                    'Accepting the order does not charge you. Payment availability is checked next.',
                                )}
                            </span>
                        </div>
                        {error && (
                            <p className="buyer-error" role="alert">
                                {error}
                            </p>
                        )}
                        <Button
                            variant="primary"
                            disabled={!accepted || busy}
                            loading={busy}
                            onClick={() => void accept()}
                        >
                            <FileCheck size={18} /> {t('Accept order')}
                        </Button>
                    </Panel>
                </div>
            </main>
        </div>
    );
}
