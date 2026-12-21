import { ownLayout, SiteLayout } from './components/SiteLayout';
import type { SitePageProps } from './components/SiteLayout';

// Port of the prototype's pages/404.astro.
export default function NotFound({ lang, contact }: SitePageProps) {
    return (
        <SiteLayout
            lang={lang}
            path="404"
            title="Page not found · Page introuvable"
            description="Elcomware"
            contact={contact}
        >
            <section className="wrap lost">
                <p className="eyebrow">Elcomware · 404</p>
                <h1>
                    Page not found. <span lang="fr">Page introuvable.</span>
                </h1>
                <p>
                    Choose a language to return home.
                    <br />
                    <span lang="fr">
                        Choisissez une langue pour revenir à l’accueil.
                    </span>
                </p>
                <a href="/en/" className="btn">
                    Home in English
                </a>
                <a href="/fr/" lang="fr" className="btn">
                    Accueil en français
                </a>
            </section>
        </SiteLayout>
    );
}

NotFound.layout = ownLayout;
