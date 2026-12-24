import { useT } from '@/lib/i18n';
import React from 'react';
import { Glyph } from './Glyph';
import { siteImageSet } from '@/lib/media-slots';

type Tool = 'develop' | 'deploy' | 'letterhead';

// The three miniature examples stay legible in either colour scheme.
function Sample({ tool }: { tool: Tool }) {
    return (
        <svg
            className="sc-sample"
            aria-hidden="true"
            viewBox="0 0 96 80"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.6"
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            {tool === 'develop' ? (
                <>
                    <path d="M30 20h13q5 0 5 5v30q0 5 5 5h14" />
                    <rect x="11" y="13" width="19" height="14" rx="2" />
                    <rect x="67" y="53" width="19" height="14" rx="2" />
                    <path
                        d="M38 40l10-10 10 10-10 10z"
                        fill="var(--gold)"
                        stroke="var(--gold)"
                    />
                    <path d="M58 40h13q5 0 5-5V22" strokeDasharray="2 4" />
                    <circle cx="76" cy="17" r="4" />
                </>
            ) : tool === 'deploy' ? (
                <>
                    <rect x="20" y="10" width="56" height="60" rx="3" />
                    <path
                        d="M29 24l3 3 6-7m-9 20 3 3 6-7"
                        stroke="var(--gold)"
                        strokeWidth="2.5"
                    />
                    <path d="M46 24h21M46 40h16M46 56h18M29 52h8v8h-8z" />
                </>
            ) : (
                <>
                    <path d="M22 12h48v61H22z" fill="#bcb5a7" stroke="none" />
                    <path d="M26 8h48v61H26z" fill="#faf7ef" stroke="none" />
                    <path
                        d="M32 18l4-4 4 4-4 4z"
                        stroke="#936220"
                        fill="#c49b58"
                    />
                    <path
                        d="M55 17h12m-9 4h9M33 33h13M33 40h34M33 44h34M33 48h25"
                        stroke="#53575d"
                        strokeWidth="1.3"
                    />
                    <path d="M33 61h34" stroke="#b88741" />
                </>
            )}
        </svg>
    );
}

export function ToolShowcase({
    lang,
    library = false,
    marker,
    title: heading,
    attrs,
}: {
    marker?: string;
    title?: string;
    attrs?: React.HTMLAttributes<HTMLElement>;
    lang: 'en' | 'fr';
    library?: boolean;
}) {
    const { t } = useT();
    const href = (slug: string) => '/' + lang + '/' + slug + '/';
    const tools = [
        {
            slug: 'develop',
            title: t('Workflow planner'),
            text: t('Map a task and find out where people have to wait.'),
        },
        {
            slug: 'deploy',
            title: t('Launch readiness check'),
            text: t('List what still needs testing, training or sign-off.'),
        },
        {
            slug: 'letterhead',
            title: t('Letterhead designer'),
            text: t('Add your logo and print a letter or save it as a PDF.'),
        },
    ] as const;
    return (
        <section
            id="tools"
            {...attrs}
            className={
                library
                    ? 'showcase sc-library'
                    : 'showcase sc-home wrap fr-section'
            }
            aria-labelledby="sc-title"
        >
            <div className="sc-grid">
                <article className="sc-identity">
                    <img
                        {...siteImageSet('identity', 1024)}
                        sizes="(max-width: 900px) 92vw, 48vw"
                        width="1024"
                        height="683"
                        alt=""
                        loading={library ? 'eager' : 'lazy'}
                    />
                    <p className="eyebrow">
                        <Glyph name="compass" size={23} />
                        {marker || t('Free questionnaire')}
                    </p>
                    <h2 id="sc-title">{heading || t('Identity discovery')}</h2>
                    <p className="stage-summary">
                        {t(
                            'Get a practical plan for making your organisation easier to recognise.',
                        )}
                    </p>
                    <a className="btn" href={href('discover')}>
                        {t('Start the questionnaire')}
                        <Glyph name="arrow" size={20} className="sc-arrow" />
                    </a>
                </article>
                <div className="sc-list">
                    {tools.map(({ slug, title, text }) => (
                        <a className="sc-row" href={href(slug)} key={slug}>
                            <Sample tool={slug} />
                            <div>
                                <h3>{title}</h3>
                                <p>{text}</p>
                            </div>
                            <Glyph
                                name="arrow"
                                size={20}
                                className="sc-arrow"
                            />
                        </a>
                    ))}
                </div>
            </div>
            <a
                className="sc-shelf"
                href={library ? '#publications' : href('resources')}
            >
                <Glyph name="folder" size={23} />
                <span>
                    {library
                        ? t('Download guides and templates')
                        : t('Explore all free resources')}
                </span>
                <span className="sc-formats" dir="ltr">
                    PDF · DOCX
                </span>
                <Glyph
                    name={library ? 'down' : 'arrow'}
                    size={21}
                    className="sc-arrow"
                />
            </a>
        </section>
    );
}
