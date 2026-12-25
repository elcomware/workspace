import {
    Section,
    useBuilderPreview,
    type Article,
} from './components/PageSection';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import { useT } from '@/lib/i18n';
export default function StudioPage({
    lang,
    path,
    contact,
    article,
}: SitePageProps & { article?: Article | null }) {
    const { layout: preview, canvas } = useBuilderPreview();
    const page = preview
        ? {
              title: preview.title[lang] || preview.title.en,
              blocks: preview.blocks,
              description: undefined,
          }
        : article;
    const defaultMeta = usePageMeta(lang, path);
    const { t } = useT();
    const meta = page
        ? { title: page.title, description: page.description ?? undefined }
        : defaultMeta;
    return (
        <SiteLayout
            lang={lang}
            path={path}
            contact={contact}
            canvas={Boolean(canvas)}
            {...meta}
        >
            <div id="page-host">
                {page ? (
                    <>
                        {!canvas?.focus && (
                            <div className="wrap pbx-title">
                                <h1>{page.title}</h1>
                            </div>
                        )}
                        {page.blocks
                            .filter(
                                (block) =>
                                    !canvas?.focus ||
                                    block.id === canvas.selected,
                            )
                            .map((block) => (
                                <Section
                                    key={block.id}
                                    block={block}
                                    lang={lang}
                                    canvas={canvas}
                                    allowCatalogueOffer
                                />
                            ))}
                    </>
                ) : (
                    <h1>{t('Page unavailable')}</h1>
                )}
            </div>
        </SiteLayout>
    );
}
StudioPage.layout = ownLayout;
