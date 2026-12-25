import { useRef, useState, type FormEvent } from 'react';
import { useT } from '@/lib/i18n';
import {
    ArrowLeft,
    ArrowRight,
    ClipboardCheck,
    FileText,
    CheckCircle2,
    Info,
} from 'lucide-react';
import {
    ownLayout,
    SiteLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { ProductCover } from './components/ProductCover';
import type { CatalogueItem } from './lib/public-catalogue';
import {
    fixedRequestFormatter,
    type FixedRequestReview,
} from './lib/fixed-request';
import { submissionHeaders } from './lib/submission';
import { briefAttribution } from './lib/briefAttribution';
import '@styles/site/catalogue.css';
import '@styles/site/fixed-request.css';

const fields = [
    'name',
    'contact',
    'organisation',
    'objective',
    'reviewed',
] as const;
type Field = (typeof fields)[number];
type Errors = Partial<Record<Field, string>>;

export default function OfferRequestPage({
    lang,
    path,
    contact,
    offer,
    fixedRequest: review,
}: SitePageProps & { offer: CatalogueItem; fixedRequest: FixedRequestReview }) {
    const { t } = useT();
    const f = fixedRequestFormatter(lang, review.currency);
    const amount = (value: string) =>
        f.money(value, review.currency, review.minor_units);
    const [state, setState] = useState<
        'idle' | 'sending' | 'received' | 'changed' | 'failed'
    >('idle');
    const [errors, setErrors] = useState<Errors>({});
    const retry = useRef<{ id: string; payload: string } | null>(null);
    const sending = useRef(false);
    const offerPath = '/' + lang + '/offers/' + offer.id + '/';
    const brief =
        '/' +
        lang +
        '/contact/?' +
        new URLSearchParams({
            service: offer.service,
            offers: offer.id,
            from_offer: offer.id,
            from_offer_lang: lang,
        });

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (sending.current || state === 'received' || state === 'changed')
            return;
        const form = new FormData(event.currentTarget);
        const text = (key: Field) => {
            const value = form.get(key);
            return typeof value === 'string' ? value.trim() : '';
        };
        const data = {
            version: review.version,
            name: text('name'),
            contact: text('contact'),
            organisation: text('organisation') || null,
            objective: text('objective') || null,
            reviewed: form.get('reviewed') === 'on',
            ...briefAttribution(
                new URLSearchParams(location.search),
                document.referrer,
                location.origin,
                [offer.id],
            ),
        };
        const payload = JSON.stringify(data);
        if (retry.current?.payload !== payload)
            retry.current = { id: crypto.randomUUID(), payload };
        sending.current = true;
        setState('sending');
        setErrors({});
        try {
            const response = await fetch(offerPath + 'request', {
                method: 'POST',
                headers: submissionHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ ...data, id: retry.current.id }),
            });
            const result: {
                received?: boolean;
                reason?: string;
                errors?: Record<string, string[]>;
            } = await response.json();
            if (response.ok && result.received === true) {
                setState('received');
            } else if (
                response.status === 409 &&
                result.reason === 'offer_changed'
            ) {
                setState('changed');
            } else {
                if (response.status === 422) {
                    const next: Errors = {};
                    for (const field of fields) {
                        const message = result.errors?.[field]?.[0];
                        if (typeof message === 'string') next[field] = message;
                    }
                    setErrors(next);
                }
                setState('failed');
            }
        } catch {
            setState('failed');
        } finally {
            sending.current = false;
        }
    }

    return (
        <SiteLayout
            lang={lang}
            path={path}
            contact={contact}
            title={t('Request this service')}
            description={review.title}
        >
            <div className="wrap pc-page pcr-page">
                <nav className="pc-breadcrumb" aria-label={t('Breadcrumb')}>
                    <a href={offerPath}>
                        <ArrowLeft size={17} /> {t('Back to offer')}
                    </a>
                    <a href={'/' + lang + '/products/'}>
                        {t('Back to catalogue')}
                    </a>
                </nav>
                <div className="pcr-layout">
                    <section className="pcr-offer" aria-labelledby="pcr-title">
                        <p className="pcr-label">
                            <ClipboardCheck size={17} />{' '}
                            {t('Fixed-scope service request')}
                        </p>
                        <h1 id="pcr-title">{review.title}</h1>
                        {offer.summary && (
                            <p className="pcr-summary">{offer.summary}</p>
                        )}
                        <a
                            className="pcr-mobile-jump btn outline"
                            href="#pcr-request-title"
                        >
                            <span>
                                {t('Reviewed total')}{' '}
                                <b>{amount(review.total)}</b>
                            </span>
                            <span>
                                {t('Request this service')}{' '}
                                <ArrowRight size={17} />
                            </span>
                        </a>
                        <div className="pcr-image">
                            <ProductCover
                                image={offer.image}
                                icon={offer.icon}
                                priority
                            />
                        </div>
                        <section className="pcr-scope">
                            <h2>
                                <ClipboardCheck size={21} />{' '}
                                {t('Reviewed scope')}
                            </h2>
                            <p>{review.scope}</p>
                        </section>
                        <section className="pcr-scope">
                            <h2>
                                <FileText size={21} /> {t('Reviewed terms')}
                            </h2>
                            <p>{review.terms}</p>
                            <small>
                                {t('Terms version')}: {review.terms_version}
                                {review.effective_to && (
                                    <>
                                        {' '}
                                        · {t('Valid until')}{' '}
                                        {f.date(review.effective_to)}
                                    </>
                                )}
                            </small>
                        </section>
                    </section>
                    <section
                        className="pcr-panel"
                        aria-labelledby="pcr-request-title"
                    >
                        <h2 id="pcr-request-title">
                            <span className="pcr-icon">
                                <ClipboardCheck size={26} />
                            </span>{' '}
                            {t('Request this service')}
                        </h2>
                        <div className="pcr-price">
                            <small>{t('Reviewed total')}</small>
                            <strong>{amount(review.total)}</strong>
                            <div>
                                <span>
                                    {t('Before tax')}{' '}
                                    <b>{amount(review.net)}</b>
                                </span>
                                <span>
                                    {t('Tax')} <b>{amount(review.tax)}</b>
                                </span>
                            </div>
                        </div>
                        <p className="pcr-note">
                            <Info size={18} />{' '}
                            {t(
                                'No payment is taken now. This is a request for review, not an accepted order.',
                            )}
                        </p>
                        {state === 'received' ? (
                            <div className="pcr-result" role="status">
                                <CheckCircle2 size={32} />
                                <h3>{t('Request received')}</h3>
                                <p>
                                    {t(
                                        'We will contact you to review your request. No payment has been taken.',
                                    )}
                                </p>
                                <a className="btn outline" href={offerPath}>
                                    {t('Back to offer')}
                                </a>
                            </div>
                        ) : (
                            <form onSubmit={submit} className="pcr-form">
                                {state === 'changed' && (
                                    <div className="pcr-result" role="alert">
                                        <Info size={22} />
                                        <p>
                                            {t(
                                                'The offer has changed. Review the latest terms before sending a new request.',
                                            )}
                                        </p>
                                        <a
                                            className="btn outline"
                                            href={offerPath}
                                        >
                                            {t('Back to offer')}
                                        </a>
                                    </div>
                                )}
                                <fieldset
                                    disabled={
                                        state === 'sending' ||
                                        state === 'changed'
                                    }
                                >
                                    <div className="pcr-fields">
                                        <label>
                                            {t('Your name')}{' '}
                                            <span aria-hidden="true">*</span>
                                            <input
                                                name="name"
                                                autoComplete="name"
                                                required
                                                maxLength={160}
                                                aria-invalid={!!errors.name}
                                            />
                                            {errors.name && (
                                                <small role="alert">
                                                    {errors.name}
                                                </small>
                                            )}
                                        </label>
                                        <label>
                                            {t('Email address')}{' '}
                                            <span aria-hidden="true">*</span>
                                            <input
                                                name="contact"
                                                type="email"
                                                autoComplete="email"
                                                required
                                                maxLength={254}
                                                aria-invalid={!!errors.contact}
                                            />
                                            {errors.contact && (
                                                <small role="alert">
                                                    {errors.contact}
                                                </small>
                                            )}
                                        </label>
                                        <label className="pcr-span">
                                            {t('Organisation')}{' '}
                                            <small>({t('optional')})</small>
                                            <input
                                                name="organisation"
                                                autoComplete="organization"
                                                maxLength={160}
                                                aria-invalid={
                                                    !!errors.organisation
                                                }
                                            />
                                            {errors.organisation && (
                                                <small role="alert">
                                                    {errors.organisation}
                                                </small>
                                            )}
                                        </label>
                                        <label className="pcr-span">
                                            {t('Your brief')}{' '}
                                            <small>({t('optional')})</small>
                                            <textarea
                                                name="objective"
                                                rows={2}
                                                maxLength={5000}
                                                placeholder={t(
                                                    'Tell us what you need.',
                                                )}
                                                aria-invalid={
                                                    !!errors.objective
                                                }
                                            />
                                            {errors.objective && (
                                                <small role="alert">
                                                    {errors.objective}
                                                </small>
                                            )}
                                        </label>
                                    </div>
                                    <label className="pcr-check">
                                        <input
                                            name="reviewed"
                                            type="checkbox"
                                            required
                                            aria-invalid={!!errors.reviewed}
                                        />
                                        <span>
                                            {t(
                                                'I have reviewed the scope, price and terms for this request.',
                                            )}
                                        </span>
                                    </label>
                                    {errors.reviewed && (
                                        <p role="alert">{errors.reviewed}</p>
                                    )}
                                    <button
                                        type="submit"
                                        className="btn"
                                        disabled={state === 'sending'}
                                    >
                                        {state === 'sending'
                                            ? t('Saving…')
                                            : t('Send request')}{' '}
                                        <ArrowRight size={18} />
                                    </button>
                                </fieldset>
                                {state === 'failed' && (
                                    <p className="pcr-error" role="alert">
                                        {t(
                                            'We could not send your request. Please try again.',
                                        )}
                                    </p>
                                )}
                                <a
                                    className="text-link pcr-question"
                                    href={brief}
                                >
                                    {t('Ask a question')}
                                </a>
                            </form>
                        )}
                    </section>
                </div>
            </div>
        </SiteLayout>
    );
}
OfferRequestPage.layout = ownLayout;
