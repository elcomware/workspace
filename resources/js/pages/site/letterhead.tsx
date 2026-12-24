import { useT } from '@/lib/i18n';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import './letterhead.css';
import { downloadRoute } from '@/lib/media-slots';
export default function LetterheadPage({ lang, path, contact }: SitePageProps) {
    const meta = usePageMeta(lang, path);
    useEffect(() => {
        void import('./lib/letterhead');
    }, []);
    const { t } = useT();
    const themes = [
        ['classic', t('Classic'), '#987136'],
        ['modern', t('Modern'), '#166359'],
        ['formal', t('Formal'), '#264367'],
    ];
    const fields = [
        ['address', t('Postal address'), 'text', 160],
        ['email', t('Email address'), 'email', 80],
        ['phone', t('Telephone'), 'tel', 36],
        ['web', t('Website'), 'text', 80],
    ] as const;

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div className="letterhead">
                <ShortHero
                    icon="pen"
                    eyebrow={t('Free design tool')}
                    title={t('Design your letterhead.')}
                    description={t(
                        'Add your logo and contact details, then print a blank sheet or write a letter to save as a PDF.',
                    )}
                />
                <section
                    className="wrap lh-editor"
                    aria-labelledby="lh-heading"
                >
                    <form id="lh-form" autoComplete="off">
                        <div className="lh-row">
                            <h2 id="lh-heading">{t('Your design')}</h2>
                            <a href="#lh-preview" className="lh-jump">
                                <Glyph name="view" size={17} />
                                {t('Preview')}
                            </a>
                        </div>
                        <fieldset>
                            <legend className="sr-only">{t('Layout')}</legend>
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
                                {t('Choose logo')}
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
                                {t('Accent colour')}
                            </label>
                        </div>
                        <div className="lh-row">
                            <small id="lh-size">
                                {t('PNG, JPG or WebP up to 2 MB')}
                            </small>
                            <button type="button" id="lh-remove" hidden>
                                <Glyph name="close" size={14} />
                                {t('Remove logo')}
                            </button>
                        </div>
                        <p role="alert" id="lh-file-error" hidden>
                            {t('Choose a valid PNG, JPG or WebP under 2 MB.')}
                        </p>
                        <div className="lh-fields">
                            <label>
                                {t('Organisation name')}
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
                                {t('Tagline or department')}
                                <input
                                    data-field="tag"
                                    type="text"
                                    dir="auto"
                                    maxLength={120}
                                />
                            </label>
                        </div>
                        <fieldset>
                            <legend>{t('Contact details')}</legend>
                            <small>
                                {t('Only filled fields appear on the sheet.')}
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
                            {t('Letter text (optional)')}
                            <textarea
                                data-field="body"
                                rows={4}
                                maxLength={2000}
                                dir="auto"
                                aria-describedby="lh-fit"
                            ></textarea>
                        </label>
                        <p id="lh-fit" role="alert" hidden>
                            {t('Shorten the letter to fit one page.')}
                        </p>
                        <p className="lh-privacy">
                            <Glyph name="shield" size={20} />
                            {t(
                                'Your details and logo stay in this tab. Save your work before leaving.',
                            )}
                        </p>
                    </form>
                    <div className="lh-preview" id="lh-preview">
                        <div className="lh-row">
                            <h3>
                                <Glyph name="view" size={18} />
                                {t('Live preview')}
                            </h3>
                            <span>A4 · 210 × 297 mm</span>
                        </div>
                        <div className="lh-stage">
                            <article
                                className="lh-paper"
                                data-style="classic"
                                aria-label={t('Letterhead preview')}
                            >
                                <div className="lh-top">
                                    <img id="lh-mark" alt="" hidden />
                                    <div>
                                        <strong className="lh-sample">
                                            {t('Your organisation')}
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
                                {t('Edit')}
                            </a>
                            <button
                                type="submit"
                                form="lh-form"
                                className="btn"
                                id="lh-print"
                                disabled
                            >
                                <Glyph name="print" size={18} />
                                {t('Print or save PDF')}
                            </button>
                        </div>
                        <small className="lh-note">
                            {t('Grey lines are preview guides only.')}
                        </small>
                        <noscript>
                            {t(
                                'Enable JavaScript to customise the preview or use the Word template below.',
                            )}
                        </noscript>
                    </div>
                </section>
                <section className="lh-next">
                    <div className="wrap">
                        <div>
                            <h2>{t('Beyond the letterhead')}</h2>
                            <p>
                                {t(
                                    'Use the editable Word template for longer letters, or explore what your brand should communicate.',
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
                                {t('Blank Word template')}
                            </a>
                            <a href={'/' + lang + '/discover/'}>
                                <Glyph name="compass" />
                                {t('Explore your identity')}
                            </a>
                            <a
                                href={
                                    '/' +
                                    lang +
                                    '/services/identity/#offer-identity'
                                }
                            >
                                <Glyph name="palette" />
                                {t('See the visual identity service')}
                            </a>
                            <a href={'/' + lang + '/contact/?service=identity'}>
                                <Glyph name="messages" />
                                {t('Discuss a custom design')}
                            </a>
                        </div>
                    </div>
                </section>
            </div>
        </SiteLayout>
    );
}
LetterheadPage.layout = ownLayout;
