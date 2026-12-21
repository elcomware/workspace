import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import { careerText } from './lib/careersText';
import { OpenRoles } from './components/OpenRoles';
import '../../../css/v11/site/careers.css';
import { siteImage } from '@/lib/media-slots';
export default function CareersPage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
    const t = careerText(lang);
    const root = '/' + lang + '/';

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div className="wrap career-page">
                <ShortHero
                    icon="briefcase"
                    eyebrow={t('Careers at Elcomware')}
                    title={t('Make everyday work easier.')}
                    description={t(
                        'Help a school simplify admissions, design a clearer identity or adapt a workspace to the people who use it.',
                    )}
                />
                <div id="open-positions" data-source={lang}>
                    <OpenRoles lang={lang} publicPage />
                    <noscript>
                        {t(
                            'Enable JavaScript to load positions and try the application form.',
                        )}
                    </noscript>
                </div>
                <section className="career-welcome">
                    <img
                        src={siteImage('studio', 640)}
                        loading="lazy"
                        alt=""
                        width="640"
                        height="360"
                    />
                    <div>
                        <h2>{t('Your first days with us')}</h2>
                        <p>
                            {t(
                                'A named colleague coordinates your arrival. Together you plan your first assignments, set up your tools and agree when to review progress.',
                            )}
                        </p>
                        <nav aria-label={t('Careers at Elcomware')}>
                            <a href={root + 'about/'}>
                                <Glyph name="people" size={18} />
                                {t('Meet the studio')}
                            </a>
                            <a href={root + 'work/'}>
                                <Glyph name="folder" size={18} />
                                {t('Explore our work')}
                            </a>
                        </nav>
                    </div>
                </section>
            </div>
        </SiteLayout>
    );
}
CareersPage.layout = ownLayout;
