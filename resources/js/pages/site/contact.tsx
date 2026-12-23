import { cx } from './lib/cx';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import { Fragment } from 'react';
import '../../../css/v11/site/brief.css';
import { siteImage } from '@/lib/media-slots';
export default function BriefPage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
    useEffect(() => {
        void import('./lib/brief');
    }, []);
    const t = (en: string, fr: string) => (lang === 'fr' ? fr : en);
    const fields = [
        {
            id: 'service',
            label: t('Service', 'Service'),
            options: [
                [
                    'identity',
                    t('Identity and media', 'Identité et communication'),
                ],
                [
                    'technology',
                    t('Digital workflows', 'Outils et processus numériques'),
                ],
                [
                    'environment',
                    t(
                        'Workspaces and labs',
                        'Espaces de travail et laboratoires',
                    ),
                ],
                [
                    'unsure',
                    t(
                        'Several services or help choosing',
                        'Plusieurs services ou à définir ensemble',
                    ),
                ],
            ],
        },
        {
            id: 'goal',
            label: t('Project type', 'Type de projet'),
            options: [
                ['launch', t('Start something new', 'Nouveau projet')],
                [
                    'upgrade',
                    t(
                        'Improve an existing setup',
                        'Amélioration de l’existant',
                    ),
                ],
                ['unsure', t('Still exploring', 'En cours de réflexion')],
            ],
        },
        {
            id: 'objective',
            label: t(
                'What should change for your team?',
                'Que souhaitez-vous changer pour votre équipe ?',
            ),
            hint: t(
                'Our school needs a simpler way for families to apply.',
                'Notre école souhaite simplifier les demandes d’inscription.',
            ),
        },
        {
            id: 'timeframe',
            label: t('Target timeframe', 'Délai souhaité'),
            options: [
                ['soon', t('Within a month', 'Sous un mois')],
                ['quarter', t('In 1–3 months', 'Dans 1 à 3 mois')],
                ['later', t('More than 3 months', 'Dans plus de 3 mois')],
                ['flexible', t('Flexible', 'Flexible')],
            ],
        },
        {
            id: 'budget',
            label: t('Budget', 'Budget'),
            optional: true,
            hint: t('Range and currency', 'Fourchette et devise'),
        },
        { id: 'name', label: t('Your name', 'Votre nom') },
        {
            id: 'organisation',
            label: t('Organisation', 'Organisation'),
            optional: true,
        },
        {
            id: 'preferred',
            label: t('Preferred contact', 'Mode de contact'),
            options: [
                ['email', t('Email', 'E-mail')],
                ['phone', t('Phone', 'Téléphone')],
                ['whatsapp', 'WhatsApp'],
            ],
        },
        {
            id: 'contact-detail',
            label: t('Email address', 'Adresse e-mail'),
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
                        eyebrow={t('Project brief', 'Cahier des charges')}
                        title={t(
                            'What would you change?',
                            'Que souhaitez-vous changer ?',
                        )}
                        description={t(
                            'Tell us what you already have and where you’d like help. One task or a whole project is welcome.',
                            'Dites-nous ce que vous avez déjà et où vous avez besoin d’aide. Vous pouvez nous confier une tâche ou un projet complet.',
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
                                {t(
                                    'Need help defining your project?',
                                    'Besoin de préciser votre projet ?',
                                )}
                            </summary>
                            {[
                                [
                                    'discover',
                                    'compass',
                                    t(
                                        'Identity discovery',
                                        'Diagnostic d’identité',
                                    ),
                                ],
                                [
                                    'develop',
                                    'layers',
                                    t(
                                        'Workflow planner',
                                        'Planificateur de processus',
                                    ),
                                ],
                                [
                                    'deploy',
                                    'rocket',
                                    t(
                                        'Launch readiness check',
                                        'Vérification avant lancement',
                                    ),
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
                        data-required={t(
                            'Please fill in this field.',
                            'Veuillez renseigner ce champ.',
                        )}
                        data-select={t(
                            'Please select an option.',
                            'Veuillez choisir une option.',
                        )}
                        data-email={t('Email address', 'Adresse e-mail')}
                        data-telephone={t(
                            'Phone number',
                            'Numéro de téléphone',
                        )}
                        data-invalid-email={t(
                            'Enter an email address such as alex@example.org.',
                            'Saisissez une adresse e-mail comme alex@example.org.',
                        )}
                        data-invalid-phone={t(
                            'Enter a phone number with 7 to 15 digits.',
                            'Saisissez un numéro de 7 à 15 chiffres.',
                        )}
                        data-retry={t('Try again', 'Réessayer')}
                        data-submit={t('Submit brief', 'Envoyer la demande')}
                    >
                        <noscript>
                            {t(
                                'Enable JavaScript to try the form.',
                                'Activez JavaScript pour tester le formulaire.',
                            )}
                        </noscript>
                        <div className="brief-progress" hidden>
                            <label htmlFor="completion">
                                {t('Required fields', 'Champs obligatoires')}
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
                                        'Certaines prestations n’ont pas pu être chargées. Vos notes sont conservées.',
                                    )}
                                </p>
                                <button type="button" id="retry-offers">
                                    {t('Try again', 'Réessayer')}
                                </button>
                                <button type="button" id="skip-offers">
                                    {t(
                                        'Continue without these services',
                                        'Continuer sans ces prestations',
                                    )}
                                </button>
                            </div>
                            <section className="requested-items" hidden>
                                <strong>
                                    {t(
                                        'Selected offers',
                                        'Offres sélectionnées',
                                    )}
                                </strong>
                                <div id="brief-items"></div>
                                <details id="brief-estimate">
                                    <summary id="estimate-label">
                                        {t(
                                            'Cost estimate',
                                            'Estimation du coût',
                                        )}
                                    </summary>
                                    <div className="brief-sum">
                                        <span>
                                            {t(
                                                'Estimated total',
                                                'Total estimé',
                                            )}
                                        </span>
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
                                                {t(
                                                    'Project scope',
                                                    'Votre projet',
                                                )}
                                            </h2>
                                        )}
                                        {field.id === 'name' && (
                                            <h2 className="wide">
                                                <Glyph name="mail" size={24} />
                                                {t(
                                                    'Contact details',
                                                    'Vos coordonnées',
                                                )}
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
                                                        (
                                                        {t(
                                                            'optional',
                                                            'facultatif',
                                                        )}
                                                        )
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
                                                                      'Choisir un service',
                                                                  )
                                                                : field.id ===
                                                                    'goal'
                                                                  ? t(
                                                                        'Choose a project type',
                                                                        'Préciser le projet',
                                                                    )
                                                                  : t(
                                                                        'Choose a timeframe',
                                                                        'Préciser le délai',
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
                                    {t('Submit brief', 'Envoyer la demande')}
                                </button>
                            </div>
                        </fieldset>
                        <div id="brief-result" hidden>
                            <div id="brief-error" hidden>
                                <p tabIndex={-1} role="alert">
                                    {t(
                                        'The brief could not be saved. Your answers are still here. Please try again.',
                                        'Enregistrement impossible. Vos réponses sont toujours visibles. Réessayez pour terminer.',
                                    )}
                                </p>
                            </div>
                            <div id="brief-rate-limit" hidden>
                                <p tabIndex={-1} role="alert">
                                    {t(
                                        'Too many attempts. Wait a moment and try again. Your answers are still here.',
                                        'Trop de tentatives. Patientez un instant puis réessayez. Vos réponses sont conservées.',
                                    )}
                                </p>
                            </div>
                            <div id="brief-conflict" hidden>
                                <p tabIndex={-1} role="alert">
                                    {t(
                                        'This brief could not be retried. Your answers are still here. Edit them, or choose to send them as a new brief only if this is a separate request.',
                                        'Impossible de renvoyer cette demande. Vos réponses sont conservées. Modifiez-les ou envoyez-les comme une nouvelle demande uniquement si votre besoin est différent.',
                                    )}
                                </p>
                                <button type="button" id="brief-new">
                                    {t(
                                        'Use as a new brief',
                                        'Créer une autre demande',
                                    )}
                                </button>
                            </div>
                            <div id="brief-success" hidden>
                                <p tabIndex={-1} role="status">
                                    {t(
                                        'We received your brief. You can save a copy.',
                                        'Nous avons reçu votre demande. Vous pouvez en télécharger une copie.',
                                    )}
                                </p>

                                <button type="button" id="brief-download">
                                    {t(
                                        'Download brief (.txt)',
                                        'Télécharger ma demande (.txt)',
                                    )}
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
