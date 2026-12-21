import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import { Interior } from './components/Interior';
import { initInterior } from './lib/interiorLive';
import { useEntries } from './lib/content';
import '../../../css/v11/site/interior.css';
import '../../../css/v11/site/librarysample.css';
import '../../../css/v11/site/front.css';
export default function InteriorPage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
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
