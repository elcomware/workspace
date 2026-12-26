import { useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import { Interior } from './components/Interior';
import { initInterior } from './lib/interiorLive';
import { useEntries } from './lib/content';
import '@styles/site/interior.css';
import '@styles/site/librarysample.css';
import '@styles/site/front.css';
export default function InteriorPage({ lang, path, contact }: SitePageProps) {
    const meta = usePageMeta(lang, path);
    const entries = useEntries();
    const { editorialState } = usePage<{ editorialState?: { story: string } }>()
        .props;
    const unavailable =
        path === 'about' && editorialState?.story === 'unavailable';
    useEffect(() => {
        const root = document.querySelector<HTMLElement>('[data-interior]');
        if (root) initInterior(root);
    }, [entries, path]);
    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            {unavailable ? (
                <div className="wrap inside">
                    <h1>{meta.title}</h1>
                </div>
            ) : (
                <Interior lang={lang} path={path} />
            )}
        </SiteLayout>
    );
}
InteriorPage.layout = ownLayout;
