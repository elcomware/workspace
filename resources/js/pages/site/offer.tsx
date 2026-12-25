import { useT } from '@/lib/i18n';
import { ArrowLeft, CheckCircle2, ArrowUpRight } from 'lucide-react';
import { productCategories } from '@/lib/product-categories';
import { Glyph } from './components/Glyph';
import { ProductCover } from './components/ProductCover';
import {
    ownLayout,
    SiteLayout,
    type SitePageProps,
} from './components/SiteLayout';
import type { CatalogueItem } from './lib/public-catalogue';
import { money } from './lib/model';
import {
    fixedRequestFormatter,
    type FixedRequestReview,
} from './lib/fixed-request';
import { briefAcquisitionQuery } from './lib/briefAttribution';
import { usePage } from '@inertiajs/react';
import '@styles/site/catalogue.css';

type Offer = CatalogueItem & {
    body: string;
    before: string;
    deliverables: string;
    after: string;
};

export default function OfferPage({
    lang,
    path,
    contact,
    offer,
    fixedRequest,
    purchaseReviewUrl,
}: SitePageProps & {
    offer: Offer;
    fixedRequest?: FixedRequestReview | null;
    purchaseReviewUrl?: string | null;
}) {
    const { t } = useT();
    const category = offer.category ? productCategories[offer.category] : null;
    const sections = [
        { label: t('Before we begin'), text: offer.before, icon: 'messages' },
        {
            label: t('What you receive'),
            text: offer.deliverables,
            icon: 'hand',
        },
        { label: t('After handover'), text: offer.after, icon: 'support' },
    ].filter(({ text }) => text.trim());
    const inclusions = offer.body
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);
    const root = `/${lang}/`;
    const { url } = usePage();
    const acquisition = briefAcquisitionQuery(
        new URLSearchParams(url.split('?')[1] ?? ''),
    );
    const requestPath =
        root +
        'offers/' +
        offer.id +
        '/request/' +
        (acquisition.size ? '?' + acquisition : '');

    const brief =
        root +
        'contact/?' +
        new URLSearchParams({
            service: offer.service,
            offers: offer.id,
            from_offer: offer.id,
            from_offer_lang: lang,
        });
    const catalogue =
        root +
        'products/' +
        (offer.category ? '?category=' + offer.category : '?category=service');
    return (
        <SiteLayout
            lang={lang}
            path={path}
            contact={contact}
            title={offer.title}
            description={offer.summary || undefined}
        >
            <div className="wrap pc-page pc-detail">
                <nav className="pc-breadcrumb" aria-label={t('Breadcrumb')}>
                    <a href={catalogue}>
                        <ArrowLeft size={16} /> {t('Back to catalogue')}
                    </a>
                    <a href={root + 'pricing/'}>
                        {t('Service planner')} <ArrowUpRight size={16} />
                    </a>
                </nav>
                <section
                    className="pc-detail-hero"
                    aria-labelledby="pc-offer-title"
                >
                    <div className="pc-product-image">
                        <ProductCover
                            image={offer.image}
                            icon={offer.icon}
                            priority
                        />
                    </div>
                    <div className="pc-detail-heading">
                        <span className="pc-badge">
                            <Glyph
                                name={category?.icon ?? 'briefcase'}
                                size={20}
                            />{' '}
                            {t(category?.label ?? 'Service offer')}
                        </span>
                        <h1 id="pc-offer-title">{offer.title}</h1>
                        {offer.summary && <p>{offer.summary}</p>}
                        <div className="pc-detail-request">
                            {purchaseReviewUrl ? (
                                <>
                                    <div className="pc-price">
                                        <strong>
                                            {t('Reviewed purchase terms')}
                                        </strong>
                                    </div>
                                    <p>
                                        {t(
                                            'Review the exact price and conditions before accepting an order.',
                                        )}
                                    </p>
                                    <a className="btn" href={purchaseReviewUrl}>
                                        {t('Review purchase terms')}{' '}
                                        <Glyph name="arrow" size={18} />
                                    </a>
                                </>
                            ) : fixedRequest ? (
                                <>
                                    <div className="pc-price">
                                        <small>{t('Reviewed total')}</small>
                                        <strong>
                                            {fixedRequestFormatter(
                                                lang,
                                                fixedRequest.currency,
                                            ).money(
                                                fixedRequest.total,
                                                fixedRequest.currency,
                                                fixedRequest.minor_units,
                                            )}
                                        </strong>
                                    </div>
                                    <p>
                                        {t(
                                            'Review the defined scope and terms before sending a request.',
                                        )}
                                    </p>
                                    <a className="btn" href={requestPath}>
                                        {t('Request this service')}{' '}
                                        <Glyph name="arrow" size={18} />
                                    </a>
                                    <a className="text-link" href={brief}>
                                        {t('Include in my brief')}
                                    </a>
                                </>
                            ) : (
                                <>
                                    <div className="pc-price">
                                        {offer.price === null ? (
                                            <strong>{t('Quote needed')}</strong>
                                        ) : (
                                            <>
                                                <small>
                                                    {t(
                                                        'Indicative starting price',
                                                    )}
                                                </small>
                                                <strong
                                                    data-money={offer.price}
                                                >
                                                    {money(offer.price, lang)}
                                                </strong>
                                            </>
                                        )}
                                    </div>
                                    <p>
                                        {t(
                                            'We will confirm the scope, availability and final price with you before work begins.',
                                        )}
                                    </p>
                                    <a className="btn" href={brief}>
                                        {t('Include in my brief')}{' '}
                                        <Glyph name="arrow" size={18} />
                                    </a>
                                </>
                            )}
                        </div>
                    </div>
                </section>
                {(inclusions.length > 0 || sections.length > 0) && (
                    <div className="pc-detail-body">
                        {inclusions.length > 0 && (
                            <section
                                className="pc-inclusions"
                                aria-labelledby="pc-inclusions-title"
                            >
                                <h2 id="pc-inclusions-title">
                                    {t('What is included')}
                                </h2>
                                <ul>
                                    {inclusions.map((line, i) => (
                                        <li key={i}>
                                            <CheckCircle2 size={20} />
                                            <span>{line}</span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        {sections.length > 0 && (
                            <section
                                className="pc-detail-scope"
                                aria-labelledby="pc-scope-title"
                            >
                                <h2 id="pc-scope-title">
                                    {t('Scope of work')}
                                </h2>
                                <dl>
                                    {sections.map(({ label, text, icon }) => (
                                        <div key={label}>
                                            <span className="pc-scope-icon">
                                                <Glyph name={icon} size={25} />
                                            </span>
                                            <div>
                                                <dt>{label}</dt>
                                                <dd>{text}</dd>
                                            </div>
                                        </div>
                                    ))}
                                </dl>
                            </section>
                        )}
                    </div>
                )}
                <div className="pc-detail-bottom">
                    <h2>{t('Need more than one offer?')}</h2>
                    <p>
                        {t(
                            'Use the service planner to combine published offers into one project brief.',
                        )}
                    </p>
                    <a
                        href={
                            root +
                            'pricing/?' +
                            new URLSearchParams({
                                service: offer.service,
                                offers: offer.id,
                            })
                        }
                        className="btn outline"
                    >
                        {t('Open the service planner')}{' '}
                        <Glyph name="arrow" size={18} />
                    </a>
                </div>
            </div>
        </SiteLayout>
    );
}
OfferPage.layout = ownLayout;
