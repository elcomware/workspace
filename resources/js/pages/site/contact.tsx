import { useT } from '@/lib/i18n';
import { cx } from './lib/cx';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import { Fragment } from 'react';
import '@styles/site/brief.css';
import { siteImage } from '@/lib/media-slots';
export default function BriefPage({ lang, path, contact }: SitePageProps) {
    const meta = usePageMeta(lang, path);
    useEffect(() => {
        void import('./lib/brief');
    }, []);
    const { t } = useT();
    const fields = [
        {
            id: 'service',
            label: t('Service'),
            options: [
                ['identity', t('Identity and media')],
                ['technology', t('Digital workflows')],
                ['environment', t('Workspaces and labs')],
                ['unsure', t('Several services or help choosing')],
            ],
        },
        {
            id: 'goal',
            label: t('Project type'),
            options: [
                ['launch', t('Start something new')],
                ['upgrade', t('Improve an existing setup')],
                ['unsure', t('Still exploring')],
            ],
        },
        {
            id: 'objective',
            label: t('What should change for your team?'),
            hint: t('Our school needs a simpler way for families to apply.'),
        },
        {
            id: 'timeframe',
            label: t('Target timeframe'),
            options: [
                ['soon', t('Within a month')],
                ['quarter', t('In 1–3 months')],
                ['later', t('More than 3 months')],
                ['flexible', t('Flexible')],
            ],
        },
        {
            id: 'budget',
            label: t('Budget'),
            optional: true,
            hint: t('Range and currency'),
        },
        { id: 'name', label: t('Your name') },
        {
            id: 'organisation',
            label: t('Organisation'),
            optional: true,
        },
        {
            id: 'preferred',
            label: t('Preferred contact'),
            options: [
                ['email', t('Email')],
                ['phone', t('Phone')],
                ['whatsapp', 'WhatsApp'],
            ],
        },
        {
            id: 'contact-detail',
            label: t('Email address'),
            hint: 'alex@example.org',
        },
    ];

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <section className="enquiry" aria-labelledby="brief-title">
                <div className="wrap brief-intro">
                    <ShortHero
                        titleId="brief-title"
                        icon="mail"
                        eyebrow={t('Project request')}
                        title={t('What would you change?')}
                        description={t(
                            'Tell us what you already have and where you’d like help. One task or a whole project is welcome.',
                        )}
                    />
                </div>
                <div className="wrap enquiry-grid">
                    <div className="brief-aside">
                        <div className="brief-plate">
                            <img
                                src={siteImage('kit')}
                                width="1024"
                                height="1024"
                                alt=""
                            />
                        </div>

                        <details className="brief-discovery">
                            <summary>
                                {t('Need help defining your project?')}
                            </summary>
                            {[
                                [
                                    'discover',
                                    'compass',
                                    t('Identity discovery'),
                                ],
                                ['develop', 'layers', t('Workflow planner')],
                                [
                                    'deploy',
                                    'rocket',
                                    t('Launch readiness check'),
                                ],
                            ].map(([slug, icon, title]) => (
                                <a href={'/' + lang + '/' + slug + '/'}>
                                    <Glyph name={icon} size={19} />
                                    {title}
                                </a>
                            ))}
                        </details>
                    </div>

                    <form
                        id="brief-form"
                        aria-labelledby="brief-title"
                        autoComplete="off"
                        noValidate
                        data-lang={lang}
                        data-required={t('Please fill in this field.')}
                        data-select={t('Please select an option.')}
                        data-email={t('Email address')}
                        data-telephone={t('Phone number')}
                        data-invalid-email={t(
                            'Enter an email address such as alex@example.org.',
                        )}
                        data-invalid-phone={t(
                            'Enter a phone number with 7 to 15 digits.',
                        )}
                        data-retry={t('Try again')}
                        data-submit={t('Submit brief')}
                        data-quote-needed={t('Quote needed')}
                        data-remove={t('Remove')}
                        data-saving={t('Saving…')}
                    >
                        <noscript>
                            {t('Enable JavaScript to try the form.')}
                        </noscript>
                        <div className="brief-progress" hidden>
                            <label htmlFor="completion">
                                {t('Required fields')}
                            </label>
                            <progress
                                id="completion"
                                value="0"
                                max="7"
                            ></progress>
                            <span id="completed-count"></span>
                        </div>
                        <fieldset disabled>
                            <div
                                className="offer-unavailable"
                                hidden
                                role="status"
                            >
                                <p>
                                    {t(
                                        'We couldn’t load every service you chose. Your notes are still here.',
                                    )}
                                </p>
                                <button type="button" id="retry-offers">
                                    {t('Try again')}
                                </button>
                                <button type="button" id="skip-offers">
                                    {t('Continue without these services')}
                                </button>
                            </div>
                            <section className="requested-items" hidden>
                                <strong>{t('Selected offers')}</strong>
                                <div id="brief-items"></div>
                                <details id="brief-estimate">
                                    <summary id="estimate-label">
                                        {t('Cost estimate')}
                                    </summary>
                                    <div className="brief-sum">
                                        <span>{t('Estimated total')}</span>
                                        <bdi id="offer-total"></bdi>
                                    </div>
                                </details>
                            </section>
                            <div className="brief-grid">
                                {fields.map((field) => (
                                    <Fragment>
                                        {field.id === 'service' && (
                                            <h2 className="wide">
                                                <Glyph
                                                    name="compass"
                                                    size={24}
                                                />
                                                {t('Project scope')}
                                            </h2>
                                        )}
                                        {field.id === 'name' && (
                                            <h2 className="wide">
                                                <Glyph name="mail" size={24} />
                                                {t('Contact details')}
                                            </h2>
                                        )}
                                        <div
                                            className={cx([
                                                'field',
                                                {
                                                    wide:
                                                        field.id ===
                                                        'objective',
                                                },
                                            ])}
                                        >
                                            <label htmlFor={field.id}>
                                                <span>{field.label}</span>
                                                {field.optional && (
                                                    <small>
                                                        {' '}
                                                        ({t('optional')})
                                                    </small>
                                                )}
                                            </label>
                                            {field.options ? (
                                                <select
                                                    id={field.id}
                                                    name={field.id}
                                                    required
                                                    aria-describedby={
                                                        field.id + '-error'
                                                    }
                                                >
                                                    {field.id !==
                                                        'preferred' && (
                                                        <option value="">
                                                            {field.id ===
                                                            'service'
                                                                ? t(
                                                                      'Choose a service',
                                                                  )
                                                                : field.id ===
                                                                    'goal'
                                                                  ? t(
                                                                        'Choose a project type',
                                                                    )
                                                                  : t(
                                                                        'Choose a timeframe',
                                                                    )}
                                                        </option>
                                                    )}
                                                    {field.options.map(
                                                        ([value, label]) => (
                                                            <option
                                                                value={value}
                                                            >
                                                                {label}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            ) : field.id === 'objective' ? (
                                                <textarea
                                                    id={field.id}
                                                    name={field.id}
                                                    required
                                                    rows={3}
                                                    maxLength={2500}
                                                    placeholder={field.hint}
                                                    aria-describedby={
                                                        field.id + '-error'
                                                    }
                                                ></textarea>
                                            ) : (
                                                <input
                                                    id={field.id}
                                                    name={field.id}
                                                    required={!field.optional}
                                                    type={
                                                        field.id ===
                                                        'contact-detail'
                                                            ? 'email'
                                                            : 'text'
                                                    }
                                                    maxLength={254}
                                                    placeholder={field.hint}
                                                    aria-describedby={
                                                        field.id + '-error'
                                                    }
                                                />
                                            )}
                                            <span
                                                className="error-message"
                                                id={field.id + '-error'}
                                            ></span>
                                        </div>
                                    </Fragment>
                                ))}
                            </div>
                            <div className="submit-row">
                                <button
                                    type="submit"
                                    className="btn"
                                    id="brief-submit"
                                >
                                    {t('Submit brief')}
                                </button>
                            </div>
                        </fieldset>
                        <div id="brief-result" hidden>
                            <div id="brief-error" hidden>
                                <p tabIndex={-1} role="alert">
                                    {t(
                                        'The brief could not be saved. Your answers are still here. Please try again.',
                                    )}
                                </p>
                            </div>
                            <div id="brief-rate-limit" hidden>
                                <p tabIndex={-1} role="alert">
                                    {t(
                                        'Too many attempts. Wait a moment and try again. Your answers are still here.',
                                    )}
                                </p>
                            </div>
                            <div id="brief-conflict" hidden>
                                <p tabIndex={-1} role="alert">
                                    {t(
                                        'This brief could not be retried. Your answers are still here. Edit them, or choose to send them as a new brief only if this is a separate request.',
                                    )}
                                </p>
                                <button type="button" id="brief-new">
                                    {t('Use as a new brief')}
                                </button>
                            </div>
                            <div id="brief-success" hidden>
                                <p tabIndex={-1} role="status">
                                    {t(
                                        'We received your brief. You can save a copy.',
                                    )}
                                </p>

                                <button type="button" id="brief-download">
                                    {t('Download brief (.txt)')}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </section>
        </SiteLayout>
    );
}
BriefPage.layout = ownLayout;
