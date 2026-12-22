import { Section, usePreview, type Article } from './components/PageSection';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
export default function StudioPage({
    lang,
    path,
    contact,
    article,
}: SitePageProps & { article?: Article | null }) {
    const preview = usePreview();
    const page = preview
        ? {
              title: preview.title[lang] || preview.title.en,
              blocks: preview.blocks,
              description: undefined,
          }
        : article;
    const meta = page
        ? { title: page.title, description: page.description ?? undefined }
        : pageMeta(lang, path);
    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div id="page-host">
                {page ? (
                    <>
                        <div className="wrap pbx-title">
                            <h1>{page.title}</h1>
                        </div>
                        {page.blocks.map((block) => (
                            <Section
                                key={block.id}
                                block={block}
                                lang={lang}
                                allowCatalogueOffer
                            />
                        ))}
                    </>
                ) : (
                    <h1>
                        {lang === 'fr'
                            ? 'Page indisponible'
                            : 'Page unavailable'}
                    </h1>
                )}
            </div>
        </SiteLayout>
    );
}
StudioPage.layout = ownLayout;
