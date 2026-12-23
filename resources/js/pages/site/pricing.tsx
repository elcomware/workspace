import { Front } from './components/Front';
import { ShortHero } from './components/ShortHero';
import { ownLayout, SiteLayout } from './components/SiteLayout';
import type { SitePageProps } from './components/SiteLayout';
import { pageMeta } from './content/titles';
import '../../../css/v11/site/front.css';

// Port of the prototype's components/Pricing.astro (service planner).
export default function Pricing({ lang, path, contact }: SitePageProps) {
    const t = (en: string, fr: string) => (lang === 'en' ? en : fr);
    const { title, description } = pageMeta(lang, path);

    return (
        <SiteLayout
            lang={lang}
            path={path}
            title={title}
            description={description}
            contact={contact}
        >
            <div className="fr-planner">
                <ShortHero
                    icon="briefcase"
                    eyebrow={t('Service planner', 'Sélection de services')}
                    title={t(
                        'What do you need help with?',
                        'De quoi avez-vous besoin ?',
                    )}
                    description={t(
                        'Explore available offers or tell us about the project you have in mind.',
                        'Découvrez les offres disponibles ou parlez-nous de votre projet.',
                    )}
                />
                <div id="front" data-source={lang} data-view="pricing">
                    <Front lang={lang} view="pricing" />
                </div>
            </div>
        </SiteLayout>
    );
}

Pricing.layout = ownLayout;
