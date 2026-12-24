import { useT } from '@/lib/i18n';
import { cx } from './lib/cx';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import { ToolShowcase } from './components/ToolShowcase';
import { downloads } from './lib/resources';
import { usePage } from '@inertiajs/react';
import { downloadRoute, type MediaSlot } from '@/lib/media-slots';
import '@styles/site/resources.css';
import '@styles/site/showcase.css';
export default function ResourcesPage({ lang, path, contact }: SitePageProps) {
    const { mediaSlots } = usePage<{ mediaSlots?: Record<string, MediaSlot> }>()
        .props;
    const meta = usePageMeta(lang, path);
    const { t } = useT();
    const href = (slug: string) => '/' + lang + '/' + slug + '/';

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div className="wrap resource-library">
                <ShortHero
                    icon="folder"
                    eyebrow={t('Resource library')}
                    title={t('Free tools & templates')}
                    description={t(
                        'Start online or download a worksheet to use with your team. No account needed.',
                    )}
                />

                <ToolShowcase lang={lang} library />
                <section className="resource">
                    <div className="copy">
                        <div className="meta">
                            <Glyph name="file" size={20} />
                            <p className="eyebrow">{t('Free tool')}</p>
                        </div>
                        <h2>{t('CV designer')}</h2>
                        <p className="description">
                            {t(
                                'Create an editable CV with a local live preview, layouts and PDF printing.',
                            )}
                        </p>
                        <div className="actions">
                            <a className="btn" href={href('cv')}>
                                <Glyph name="pen" size={19} />
                                {t('Create your CV')}
                            </a>
                        </div>
                    </div>
                </section>

                {downloads.map((file) => {
                    const item = file[lang];
                    const slot =
                        mediaSlots?.[`site.download.${file.id}.${lang}`];
                    const download = slot?.url
                        ? downloadRoute(file.id, lang)
                        : null;
                    const preview = download ? slot?.preview : null;
                    const publication = file.id === 'letterhead-guide';
                    const related = {
                        'letterhead-guide': [
                            'insights/brand-guide',
                            'book',
                            t('Read the related article'),
                        ],
                        'identity-profile': [
                            'discover',
                            'messages',
                            t('Take the questionnaire'),
                        ],
                        letterhead: ['letterhead', 'pen', t('Design online')],
                        'workflow-plan': [
                            'develop',
                            'tree',
                            t('Open the planner'),
                        ],
                        'launch-check': ['deploy', 'rocket', t('Check online')],
                    }[file.id];
                    return (
                        <section
                            key={file.id}
                            className={cx([
                                'resource',
                                {
                                    feature: publication,
                                    'without-sample': !preview,
                                },
                            ])}
                            id={publication ? 'publications' : file.id}
                            aria-labelledby={'heading-' + file.id}
                        >
                            {file.id === 'letterhead' && (
                                <span id="templates" aria-hidden="true"></span>
                            )}
                            {preview && (
                                <figure className="sample">
                                    <img
                                        src={preview}
                                        width="500"
                                        height="707"
                                        alt=""
                                        loading="lazy"
                                    />
                                </figure>
                            )}
                            <div className="copy">
                                <div className="meta">
                                    <Glyph name={file.icon} size={20} />
                                    <p className="eyebrow">{item.marker}</p>
                                    {download && (
                                        <span lang="en">
                                            {file.format.toUpperCase()}
                                        </span>
                                    )}
                                </div>
                                <h2 id={'heading-' + file.id}>{item.title}</h2>
                                <p className="description">{item.text}</p>
                                <div className="actions">
                                    {download && (
                                        <a
                                            className={
                                                publication ? 'btn' : 'download'
                                            }
                                            href={download}
                                            download
                                        >
                                            <Glyph name="cloud" size={19} />
                                            {item.action}
                                        </a>
                                    )}
                                    <a className="tool" href={href(related[0])}>
                                        <Glyph name={related[1]} size={18} />
                                        {related[2]}
                                    </a>
                                </div>
                            </div>
                        </section>
                    );
                })}

                <section className="library-journal">
                    <div>
                        <h2>{t('From the studio journal')}</h2>
                        <p className="description">
                            {t(
                                'Try a short exercise with your team, from testing a brand guide to planning a shared desk.',
                            )}
                        </p>
                    </div>
                    <a className="tool" href={href('insights')}>
                        <Glyph name="book" size={20} />
                        {t('Browse articles')}
                    </a>
                </section>
            </div>
        </SiteLayout>
    );
}
ResourcesPage.layout = ownLayout;
