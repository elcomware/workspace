import { useEffect } from 'react';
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
    useEffect(() => {
        const root = document.querySelector<HTMLElement>('[data-interior]');
        if (root) initInterior(root, entries);
    }, [entries, path]);
    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <Interior lang={lang} path={path} />
        </SiteLayout>
    );
}
InteriorPage.layout = ownLayout;
