import { useT } from '@/lib/i18n';
import { Glyph } from './components/Glyph';
import { ShortHero } from './components/ShortHero';
import {
    ownLayout,
    SiteLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { money } from './lib/model';
import '@styles/site/interior.css';

type Offer = {
    id: string;
    title: string;
    summary: string;
    body: string;
    before: string;
    deliverables: string;
    after: string;
    service: string;
    price: number | null;
};

export default function OfferPage({
    lang,
    path,
    contact,
    offer,
}: SitePageProps & { offer: Offer }) {
    const { t } = useT();
    const sections = [
        {
            label: t('Before we begin'),
            text: offer.before,
        },
        {
            label: t('What you receive'),
            text: offer.deliverables,
        },
        { label: t('After handover'), text: offer.after },
    ].filter(({ text }) => text.trim());
    const inclusions = offer.body
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);
    const brief = `/${lang}/contact/?${new URLSearchParams({
        service: offer.service,
        offers: offer.id,
        from_offer: offer.id,
        from_offer_lang: lang,
    })}`;
    return (
        <SiteLayout
            lang={lang}
            path={path}
            contact={contact}
            title={offer.title}
            description={offer.summary || undefined}
        >
            <div className="wrap inside offer-detail">
                <ShortHero
                    icon="briefcase"
                    eyebrow={t('Service offer')}
                    title={offer.title}
                    description={offer.summary}
                >
                    <a className="return" href={`/${lang}/pricing/`}>
                        <Glyph name="arrow" size={18} />
                        {t('All offers')}
                    </a>
                </ShortHero>
                {sections.length > 0 && (
                    <section
                        className="row offer-detail-scope"
                        aria-label={t('Scope of work')}
                    >
                        <dl className="offer-scope">
                            {sections.map(({ label, text }) => (
                                <div key={label}>
                                    <dt>{label}</dt>
                                    <dd>{text}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                )}
                {inclusions.length > 0 && (
                    <section className="row">
                        <h2>{t('What is included')}</h2>
                        <ul>
                            {inclusions.map((line, i) => (
                                <li key={i}>{line}</li>
                            ))}
                        </ul>
                    </section>
                )}
                <section className="row offer-next">
                    {offer.price !== null && (
                        <div className="package-price">
                            <span>{t('Indicative starting price')}</span>
                            <strong data-money={offer.price}>
                                {money(offer.price, lang)}
                            </strong>
                        </div>
                    )}
                    <a className="btn" href={brief}>
                        {t('Include in my brief')}
                        <Glyph name="arrow" size={18} />
                    </a>
                </section>
            </div>
        </SiteLayout>
    );
}
OfferPage.layout = ownLayout;
