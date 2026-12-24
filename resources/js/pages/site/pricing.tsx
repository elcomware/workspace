import { useT } from '@/lib/i18n';
import { Front } from './components/Front';
import { ShortHero } from './components/ShortHero';
import { ownLayout, SiteLayout } from './components/SiteLayout';
import type { SitePageProps } from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import '@styles/site/front.css';

// Port of the prototype's components/Pricing.astro (service planner).
export default function Pricing({ lang, path, contact }: SitePageProps) {
    const { t } = useT();
    const { title, description } = usePageMeta(lang, path);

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
                    eyebrow={t('Service planner')}
                    title={t('What do you need help with?')}
                    description={t(
                        'Explore available offers or tell us about the project you have in mind.',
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
