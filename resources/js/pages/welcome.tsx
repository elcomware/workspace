import { usePreview, type Article } from './site/components/PageSection';
import { Front } from './site/components/Front';
import { ownLayout, SiteLayout } from './site/components/SiteLayout';
import type { SitePageProps } from './site/components/SiteLayout';
import { usePageMeta } from './site/content/titles';
import '@styles/site/front.css';

// Public home page: port of the prototype's /en/ and /fr/ (components/PublicHome.astro).
export default function Welcome({
    lang = 'en',
    contact,
    homepage,
}: Partial<SitePageProps> & { homepage?: Article | null }) {
    const preview = usePreview(true);
    const { title, description } = usePageMeta(lang, '');

    return (
        <SiteLayout
            lang={lang}
            path=""
            title={title}
            description={homepage?.description || description}
            contact={contact}
        >
            <div id="front" data-source={lang} data-view="home">
                <Front
                    lang={lang}
                    view="home"
                    blocks={preview?.blocks ?? homepage?.blocks}
                />
            </div>
        </SiteLayout>
    );
}

Welcome.layout = ownLayout;
