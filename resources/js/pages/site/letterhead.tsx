import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import './letterhead.css';
import { downloadRoute } from '@/lib/media-slots';
export default function LetterheadPage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
    useEffect(() => {
        void import('./lib/letterhead');
    }, []);
    const t = (en: string, fr: string) => (lang === 'fr' ? fr : en);
    const themes = [
        ['classic', t('Classic', 'Classique'), '#987136'],
        ['modern', t('Modern', 'Moderne'), '#166359'],
        ['formal', t('Formal', 'Officiel'), '#264367'],
    ];
    const fields = [
        ['address', t('Postal address', 'Adresse postale'), 'text', 160],
        ['email', t('Email address', 'Adresse e-mail'), 'email', 80],
        ['phone', t('Telephone', 'Téléphone'), 'tel', 36],
        ['web', t('Website', 'Site web'), 'text', 80],
    ] as const;

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div className="letterhead">
                <ShortHero
                    icon="pen"
                    eyebrow={t('Free design tool', 'Outil de création gratuit')}
                    title={t(
                        'Design your letterhead.',
                        'Créez votre papier à en-tête.',
                    )}
                    description={t(
                        'Add your logo and contact details, then print a blank sheet or write a letter to save as a PDF.',
                        'Ajoutez votre logo et vos coordonnées. Imprimez une feuille vierge ou rédigez une lettre à enregistrer en PDF.',
                    )}
                />
                <section
                    className="wrap lh-editor"
                    aria-labelledby="lh-heading"
                >
                    <form id="lh-form" autoComplete="off">
                        <div className="lh-row">
                            <h2 id="lh-heading">
                                {t('Your design', 'Votre modèle')}
                            </h2>
                            <a href="#lh-preview" className="lh-jump">
                                <Glyph name="view" size={17} />
                                {t('Preview', 'Aperçu')}
                            </a>
                        </div>
                        <fieldset>
                            <legend className="sr-only">
                                {t('Layout', 'Mise en page')}
                            </legend>
                            <div className="lh-options">
                                {themes.map(([key, name, color], i) => (
                                    <label
                                        style={
                                            {
                                                '--sample': color,
                                            } as React.CSSProperties
                                        }
                                    >
                                        <input
                                            className="sr-only"
                                            type="radio"
                                            defaultChecked={i === 0}
                                            name="layout"
                                            defaultValue={key}
                                            data-tone={color}
                                        />
                                        <span
                                            className="lh-swatch"
                                            aria-hidden="true"
                                            data-style={key}
                                        >
                                            <i></i>
                                        </span>
                                        {name}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <div className="lh-tools">
                            <label className="lh-upload">
                                <Glyph name="folder" size={18} />
                                {t('Choose logo', 'Choisir un logo')}
                                <input
                                    id="lh-logo"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    aria-describedby="lh-size lh-file-error"
                                />
                            </label>
                            <label className="lh-accent">
                                <input
                                    id="lh-colour"
                                    type="color"
                                    defaultValue={themes[0][2]}
                                />
                                {t('Accent colour', 'Couleur')}
                            </label>
                        </div>
                        <div className="lh-row">
                            <small id="lh-size">
                                {t(
                                    'PNG, JPG or WebP up to 2 MB',
                                    'PNG, JPG ou WebP de 2 Mo maximum',
                                )}
                            </small>
                            <button type="button" id="lh-remove" hidden>
                                <Glyph name="close" size={14} />
                                {t('Remove logo', 'Retirer le logo')}
                            </button>
                        </div>
                        <p role="alert" id="lh-file-error" hidden>
                            {t(
                                'Choose a valid PNG, JPG or WebP under 2 MB.',
                                'Choisissez une image PNG, JPG ou WebP valide de moins de 2 Mo.',
                            )}
                        </p>
                        <div className="lh-fields">
                            <label>
                                {t(
                                    'Organisation name',
                                    'Nom de l’organisation',
                                )}
                                <input
                                    id="lh-name"
                                    data-field="name"
                                    type="text"
                                    dir="auto"
                                    maxLength={96}
                                    required
                                    pattern=".*\S.*"
                                />
                            </label>
                            <label>
                                {t(
                                    'Tagline or department',
                                    'Devise ou service',
                                )}
                                <input
                                    data-field="tag"
                                    type="text"
                                    dir="auto"
                                    maxLength={120}
                                />
                            </label>
                        </div>
                        <fieldset>
                            <legend>
                                {t('Contact details', 'Coordonnées')}
                            </legend>
                            <small>
                                {t(
                                    'Only filled fields appear on the sheet.',
                                    'Seuls les champs renseignés figurent sur la feuille.',
                                )}
                            </small>
                            <div className="lh-fields">
                                {fields.map(([key, label, type, length]) => (
                                    <label>
                                        {label}
                                        <input
                                            data-field={key}
                                            type={type}
                                            dir={
                                                key === 'address'
                                                    ? 'auto'
                                                    : 'ltr'
                                            }
                                            maxLength={length}
                                        />
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <label className="lh-field">
                            {t(
                                'Letter text (optional)',
                                'Texte de la lettre (facultatif)',
                            )}
                            <textarea
                                data-field="body"
                                rows={4}
                                maxLength={2000}
                                dir="auto"
                                aria-describedby="lh-fit"
                            ></textarea>
                        </label>
                        <p id="lh-fit" role="alert" hidden>
                            {t(
                                'Shorten the letter to fit one page.',
                                'Raccourcissez la lettre pour tenir sur une page.',
                            )}
                        </p>
                        <p className="lh-privacy">
                            <Glyph name="shield" size={20} />
                            {t(
                                'Your details and logo stay in this tab. Save your work before leaving.',
                                'Vos données et votre logo restent dans cet onglet. Enregistrez le résultat avant de quitter la page.',
                            )}
                        </p>
                    </form>
                    <div className="lh-preview" id="lh-preview">
                        <div className="lh-row">
                            <h3>
                                <Glyph name="view" size={18} />
                                {t('Live preview', 'Aperçu en direct')}
                            </h3>
                            <span>A4 · 210 × 297 mm</span>
                        </div>
                        <div className="lh-stage">
                            <article
                                className="lh-paper"
                                data-style="classic"
                                aria-label={t(
                                    'Letterhead preview',
                                    'Aperçu du papier à en-tête',
                                )}
                            >
                                <div className="lh-top">
                                    <img id="lh-mark" alt="" hidden />
                                    <div>
                                        <strong className="lh-sample">
                                            {t(
                                                'Your organisation',
                                                'Votre organisation',
                                            )}
                                        </strong>
                                        <strong
                                            data-copy="name"
                                            translate="no"
                                            dir="auto"
                                        ></strong>
                                        <span
                                            data-copy="tag"
                                            translate="no"
                                            dir="auto"
                                        ></span>
                                    </div>
                                </div>
                                <div className="lh-body">
                                    <div
                                        className="lh-sample"
                                        aria-hidden="true"
                                    >
                                        {Array.from({ length: 11 }, () => (
                                            <i></i>
                                        ))}
                                    </div>
                                    <div
                                        data-copy="body"
                                        translate="no"
                                        dir="auto"
                                    ></div>
                                </div>
                                <div className="lh-bottom" translate="no">
                                    {fields.map(([key]) => (
                                        <bdi
                                            data-copy={key}
                                            dir={
                                                key === 'address'
                                                    ? 'auto'
                                                    : 'ltr'
                                            }
                                        ></bdi>
                                    ))}
                                </div>
                            </article>
                        </div>
                        <div className="lh-actions">
                            <a href="#lh-heading" className="lh-jump">
                                <Glyph name="pen" size={16} />
                                {t('Edit', 'Modifier')}
                            </a>
                            <button
                                type="submit"
                                form="lh-form"
                                className="btn"
                                id="lh-print"
                                disabled
                            >
                                <Glyph name="print" size={18} />
                                {t(
                                    'Print or save PDF',
                                    'Imprimer ou enregistrer en PDF',
                                )}
                            </button>
                        </div>
                        <small className="lh-note">
                            {t(
                                'Grey lines are preview guides only.',
                                'Les lignes grises disparaissent à l’impression.',
                            )}
                        </small>
                        <noscript>
                            {t(
                                'Enable JavaScript to customise the preview or use the Word template below.',
                                'Activez JavaScript pour personnaliser l’aperçu ou utilisez le modèle Word ci-dessous.',
                            )}
                        </noscript>
                    </div>
                </section>
                <section className="lh-next">
                    <div className="wrap">
                        <div>
                            <h2>
                                {t(
                                    'Beyond the letterhead',
                                    'Au-delà du papier à en-tête',
                                )}
                            </h2>
                            <p>
                                {t(
                                    'Use the editable Word template for longer letters, or explore what your brand should communicate.',
                                    'Utilisez le modèle Word pour les courriers plus longs ou précisez le message que votre identité doit transmettre.',
                                )}
                            </p>
                        </div>
                        <div className="lh-links">
                            <a
                                href={downloadRoute('letterhead', lang)}
                                id="lh-download"
                                download
                            >
                                <Glyph name="file" />
                                {t('Blank Word template', 'Modèle Word vierge')}
                            </a>
                            <a href={'/' + lang + '/discover/'}>
                                <Glyph name="compass" />
                                {t(
                                    'Explore your identity',
                                    'Explorer votre identité',
                                )}
                            </a>
                            <a
                                href={
                                    '/' +
                                    lang +
                                    '/services/identity/#offer-identity'
                                }
                            >
                                <Glyph name="palette" />
                                {t(
                                    'See the visual identity service',
                                    'Voir la prestation d’identité visuelle',
                                )}
                            </a>
                            <a href={'/' + lang + '/contact/?service=identity'}>
                                <Glyph name="messages" />
                                {t(
                                    'Discuss a custom design',
                                    'Demander un modèle sur mesure',
                                )}
                            </a>
                        </div>
                    </div>
                </section>
            </div>
        </SiteLayout>
    );
}
LetterheadPage.layout = ownLayout;
