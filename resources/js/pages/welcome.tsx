import { useT } from '@/lib/i18n';
import { useBuilderPreview, type Article } from './site/components/PageSection';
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
    editorialState,
    previewRequest,
}: Partial<SitePageProps> & {
    homepage?: Article | null;
    editorialState?: { home: string; story: string };
    previewRequest?: boolean;
}) {
    const { layout: preview, canvas } = useBuilderPreview(true);
    const { title, description } = usePageMeta(lang, '');
    const { t } = useT();
    const unavailable = editorialState?.home === 'unavailable' && !preview;

    return (
        <SiteLayout
            lang={lang}
            path=""
            title={
                unavailable
                    ? t('This page is no longer available.')
                    : homepage?.title || title
            }
            description={
                unavailable ? '' : (homepage?.description ?? description)
            }
            contact={contact}
            canvas={Boolean(canvas)}
        >
            <div id="front" data-source={lang} data-view="home">
                {unavailable && !previewRequest ? (
                    <div className="wrap fr-section">
                        <h1>{t('This page is no longer available.')}</h1>
                    </div>
                ) : (
                    <Front
                        lang={lang}
                        view="home"
                        blocks={preview?.blocks ?? homepage?.blocks}
                        canvas={canvas}
                        homeUnavailable={unavailable}
                        storyUnavailable={
                            editorialState?.story === 'unavailable' && !preview
                        }
                    />
                )}
            </div>
        </SiteLayout>
    );
}

Welcome.layout = ownLayout;
