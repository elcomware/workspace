import { useT } from '@/lib/i18n';
import { Glyph } from './Glyph';
import { LibrarySample } from './LibrarySample';
import type { Lang } from '../lib/model';

/** Preserve the established development concepts and public anchor addresses. */
export function DevelopmentProducts({ lang }: { lang: Lang }) {
    const { t } = useT();
    return (
        <section
            className="pc-development"
            aria-labelledby="pc-development-heading"
        >
            <div className="pc-section-heading">
                <div>
                    <p className="eyebrow">{t('In the workshop')}</p>
                    <h2 id="pc-development-heading">
                        {t('Products in development')}
                    </h2>
                    <p>
                        {t(
                            'Two tools we’re developing for the people who build websites and prepare books for publication.',
                        )}
                    </p>
                </div>
                <a className="text-link" href={`/${lang}/resources/`}>
                    {t('Browse free publications')}{' '}
                    <Glyph name="arrow" size={18} />
                </a>
            </div>
            <div className="pc-development-grid">
                {['Studiora', 'BookSmith'].map((name) => (
                    <article
                        className="pc-development-card"
                        id={name.toLowerCase()}
                        key={name}
                    >
                        <div className="product-visual" aria-hidden="true">
                            {name === 'Studiora' ? (
                                <LibrarySample />
                            ) : (
                                <div className="book-spread">
                                    <div className="cover">
                                        <span>Aa</span>
                                        <i />
                                    </div>
                                    <div className="page">
                                        <b>A</b>
                                        <i />
                                        <i />
                                    </div>
                                </div>
                            )}
                        </div>
                        <div className="pc-development-copy">
                            <span className="pc-badge">
                                <Glyph
                                    name={
                                        name === 'Studiora' ? 'panels' : 'book'
                                    }
                                    size={18}
                                />{' '}
                                {t('In development')}
                            </span>
                            <h3>{name}</h3>
                            <p>
                                {name === 'Studiora'
                                    ? t(
                                          'Design a website visually, arrange each section and check the layout on different screens before handing it over.',
                                      )
                                    : t(
                                          'Prepare a manuscript for publication and work on its cover and interior pages together.',
                                      )}
                            </p>
                            <a
                                className="text-link"
                                href={`/${lang}/${name === 'Studiora' ? 'work/library' : 'resources'}/`}
                            >
                                {name === 'Studiora'
                                    ? t('Explore a website concept')
                                    : t('Browse free publications')}{' '}
                                <Glyph name="arrow" size={18} />
                            </a>
                        </div>
                    </article>
                ))}
            </div>
        </section>
    );
}
