import { useT } from '@/lib/i18n';
import { ownLayout, SiteLayout } from './components/SiteLayout';
import type { SitePageProps } from './components/SiteLayout';

// Port of the prototype's pages/404.astro.
export default function NotFound({ lang, contact }: SitePageProps) {
    const { t } = useT();
    return (
        <SiteLayout
            lang={lang}
            path="404"
            title={t('Page not found')}
            description="Elcomware"
            contact={contact}
        >
            <section className="wrap lost">
                <p className="eyebrow">Elcomware · 404</p>
                <h1>{t('Page not found.')}</h1>
                <p>{t('Choose a language to return home.')}</p>
                <a href="/en/" lang="en" className="btn">
                    English
                </a>
                <a href="/fr/" lang="fr" className="btn">
                    Français
                </a>
            </section>
        </SiteLayout>
    );
}

NotFound.layout = ownLayout;
