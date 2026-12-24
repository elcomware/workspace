import { useT } from '@/lib/i18n';
import { useEffect, useState } from 'react';
import { Glyph } from './Glyph';
import type { Lang } from '../lib/model';
import '@styles/site/work-proof.css';

const evidence = '/showcases/workspace-editor/';
const evidenceFiles = {
    desktop: {
        before: 'before-desktop.webp',
        after: 'after-desktop.webp',
        width: 1440,
        height: 900,
    },
    mobile: {
        before: 'before-mobile.webp',
        after: 'after-mobile.webp',
        width: 390,
        height: 900,
    },
} as const;

export function WorkspaceCaseTeaser({ lang }: { lang: Lang }) {
    const { t } = useT();
    return (
        <section
            className="case-teaser"
            aria-labelledby="workspace-proof-title"
        >
            <div className="case-teaser-image">
                <img
                    src={evidence + evidenceFiles.desktop.after}
                    alt={t(
                        'After: desktop offer editor with French controls and French draft',
                    )}
                    width={1440}
                    height={900}
                    loading="lazy"
                    decoding="async"
                />
            </div>
            <div>
                <p className="eyebrow">
                    <Glyph name="monitor" size={19} /> {t('First-party work')}
                </p>
                <h2 id="workspace-proof-title">
                    {t('A bilingual publishing desk')}
                </h2>
                <p>
                    {t(
                        'See the same content editor before and after its French interface was completed.',
                    )}
                </p>
                <a
                    className="btn"
                    href={'/' + lang + '/work/workspace-editor/'}
                >
                    {t('Read the case study')} <Glyph name="arrow" size={18} />
                </a>
            </div>
        </section>
    );
}

function Comparison({ device }: { device: keyof typeof evidenceFiles }) {
    const { t } = useT();
    const file = evidenceFiles[device];
    const alt =
        device === 'desktop'
            ? {
                  before: t(
                      'Before: desktop offer editor with mixed English and French labels',
                  ),
                  after: t(
                      'After: desktop offer editor with French controls and French draft',
                  ),
              }
            : {
                  before: t(
                      'Before: mobile offer editor with English controls',
                  ),
                  after: t('After: mobile offer editor with French controls'),
              };
    return (
        <div className={'case-comparison case-' + device}>
            {(['before', 'after'] as const).map((phase) => (
                <figure key={phase}>
                    <figcaption>
                        <strong>
                            {phase === 'before'
                                ? t('Before the update')
                                : t('After the update')}
                        </strong>
                    </figcaption>
                    <a
                        href={evidence + file[phase]}
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <img
                            src={evidence + file[phase]}
                            alt={alt[phase]}
                            width={file.width}
                            height={file.height}
                            loading={device === 'desktop' ? 'eager' : 'lazy'}
                            decoding="async"
                        />
                        <span className="case-full-image">
                            {t('Open the full screenshot')}{' '}
                            <Glyph name="arrow" size={14} />
                        </span>
                    </a>
                    {device === 'desktop' && (
                        <p>
                            {phase === 'before'
                                ? t(
                                      'The French account still showed English controls around the French draft.',
                                  )
                                : t(
                                      'The editor controls, field labels and actions now follow the account language.',
                                  )}
                        </p>
                    )}
                </figure>
            ))}
        </div>
    );
}

/** Progressive catalogue: without JavaScript all three sections remain readable. */
export function WorkspaceProof() {
    const { t } = useT();
    const [active, setActive] = useState(0);
    const [enabled, setEnabled] = useState(false);
    useEffect(() => setEnabled(true), []);
    const pages = [
        {
            title: t('Desktop comparison'),
            content: <Comparison device="desktop" />,
        },
        {
            title: t('Mobile comparison'),
            content: (
                <>
                    <Comparison device="mobile" />
                    <p>
                        {t(
                            'The same labelled fields and save controls remain available on a narrow screen.',
                        )}
                    </p>
                </>
            ),
        },
        {
            title: t('What changed'),
            content: (
                <div className="case-notes">
                    <ul>
                        <li>
                            {t('One shared source for interface translations.')}
                        </li>
                        <li>
                            {t(
                                'Editor language and preview language can be chosen independently.',
                            )}
                        </li>
                        <li>
                            {t(
                                'Draft content stays editable; changing the interface language does not translate the text you wrote.',
                            )}
                        </li>
                    </ul>
                    <div>
                        <h3>{t('How we checked it')}</h3>
                        <p>
                            {t(
                                'We exercised the real editor in a local browser in both languages, checked desktop and mobile layouts, and verified that the sample draft was not published.',
                            )}
                        </p>
                    </div>
                </div>
            ),
        },
    ];
    const move = (delta: number) =>
        setActive((current) =>
            Math.min(pages.length - 1, Math.max(0, current + delta)),
        );
    return (
        <section className="case-proof" aria-label={t('Proof catalogue')}>
            <div className="case-proof-heading">
                <p className="eyebrow">{t('Real product demonstration')}</p>
                <p>
                    {t(
                        'Same local test account, sample content and screen size. No client data or customer results are shown.',
                    )}
                </p>
            </div>
            <nav
                className="case-pagination"
                aria-label={t('Proof catalogue')}
                hidden={!enabled}
                onKeyDown={(event) => {
                    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight')
                        return;
                    const rtl =
                        getComputedStyle(event.currentTarget).direction ===
                        'rtl';
                    event.preventDefault();
                    move(
                        (event.key === 'ArrowRight' ? 1 : -1) * (rtl ? -1 : 1),
                    );
                }}
            >
                <button
                    type="button"
                    disabled={active === 0}
                    onClick={() => move(-1)}
                    aria-controls="case-pages"
                >
                    <span aria-hidden="true">←</span> {t('Previous page')}
                </button>
                <div className="case-page-numbers">
                    {pages.map((page, index) => (
                        <button
                            key={page.title}
                            type="button"
                            aria-current={index === active ? 'page' : undefined}
                            aria-label={
                                t('Page :page of :total', {
                                    page: index + 1,
                                    total: pages.length,
                                }) +
                                ' · ' +
                                page.title
                            }
                            onClick={() => setActive(index)}
                            aria-controls="case-pages"
                        >
                            {String(index + 1).padStart(2, '0')}
                        </button>
                    ))}
                </div>
                <button
                    type="button"
                    disabled={active === pages.length - 1}
                    onClick={() => move(1)}
                    aria-controls="case-pages"
                >
                    {t('Next page')} <span aria-hidden="true">→</span>
                </button>
                <span className="case-page-status" aria-live="polite">
                    {t('Page :page of :total', {
                        page: active + 1,
                        total: pages.length,
                    })}{' '}
                    · {pages[active].title}
                </span>
            </nav>
            <div id="case-pages">
                {pages.map((page, index) => (
                    <section
                        key={page.title}
                        className="case-spread"
                        hidden={enabled && active !== index}
                        data-case-page={index + 1}
                    >
                        <h2>{page.title}</h2>
                        {page.content}
                    </section>
                ))}
            </div>
        </section>
    );
}
