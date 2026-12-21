import { cx } from './lib/cx';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import { ToolShowcase } from './components/ToolShowcase';
import { downloads, downloadPath } from './lib/resources';
import '../../../css/v11/site/resources.css';
import '../../../css/v11/site/showcase.css';
export default function ResourcesPage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
    const t = (en: string, fr: string) => (lang === 'fr' ? fr : en);
    const href = (slug: string) => '/' + lang + '/' + slug + '/';

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div className="wrap resource-library">
                <ShortHero
                    icon="folder"
                    eyebrow={t(
                        'Resource library',
                        'Bibliothèque de ressources',
                    )}
                    title={t(
                        'Free tools & templates',
                        'Outils et modèles gratuits',
                    )}
                    description={t(
                        'Start online or download a worksheet to use with your team. No account needed.',
                        'Commencez en ligne ou téléchargez une fiche pour votre équipe. Aucun compte requis.',
                    )}
                />

                <ToolShowcase lang={lang} library />

                {downloads.map((file) => {
                    const item = file[lang];
                    const publication = file.id === 'letterhead-guide';
                    const related = {
                        'letterhead-guide': [
                            'insights/brand-guide',
                            'book',
                            t(
                                'Read the related article',
                                'Lire l’article associé',
                            ),
                        ],
                        'identity-profile': [
                            'discover',
                            'messages',
                            t(
                                'Take the questionnaire',
                                'Faire le questionnaire',
                            ),
                        ],
                        letterhead: [
                            'letterhead',
                            'pen',
                            t('Design online', 'Créer en ligne'),
                        ],
                        'workflow-plan': [
                            'develop',
                            'tree',
                            t('Open the planner', 'Planifier en ligne'),
                        ],
                        'launch-check': [
                            'deploy',
                            'rocket',
                            t('Check online', 'Vérifier en ligne'),
                        ],
                    }[file.id];
                    return (
                        <section
                            className={cx([
                                'resource',
                                { feature: publication },
                            ])}
                            id={publication ? 'publications' : file.id}
                            aria-labelledby={'heading-' + file.id}
                        >
                            {file.id === 'letterhead' && (
                                <span id="templates" aria-hidden="true"></span>
                            )}
                            <figure className="sample">
                                <img
                                    src={downloadPath(file, lang, true)}
                                    width="500"
                                    height="707"
                                    alt=""
                                    loading="lazy"
                                />
                            </figure>
                            <div className="copy">
                                <div className="meta">
                                    <Glyph name={file.icon} size={20} />
                                    <p className="eyebrow">{item.marker}</p>
                                    <span lang="en">
                                        {file.format.toUpperCase()}
                                    </span>
                                </div>
                                <h2 id={'heading-' + file.id}>{item.title}</h2>
                                <p className="description">{item.text}</p>
                                <div className="actions">
                                    <a
                                        className={
                                            publication ? 'btn' : 'download'
                                        }
                                        href={downloadPath(file, lang)}
                                        download
                                    >
                                        <Glyph name="cloud" size={19} />
                                        {item.action}
                                    </a>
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
                        <h2>
                            {t(
                                'From the studio journal',
                                'Dans le journal du studio',
                            )}
                        </h2>
                        <p className="description">
                            {t(
                                'Try a short exercise with your team, from testing a brand guide to planning a shared desk.',
                                'Testez votre charte graphique ou préparez un bureau partagé grâce à des exercices courts à faire en équipe.',
                            )}
                        </p>
                    </div>
                    <a className="tool" href={href('insights')}>
                        <Glyph name="book" size={20} />
                        {t('Browse articles', 'Parcourir les articles')}
                    </a>
                </section>
            </div>
        </SiteLayout>
    );
}
ResourcesPage.layout = ownLayout;
