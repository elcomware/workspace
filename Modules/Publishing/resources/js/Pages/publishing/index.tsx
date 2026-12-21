import { Head } from '@inertiajs/react';
import { useView } from '@/hooks/use-view';
import { CmsScreen } from '../../Components/cms/cms-screen';
import { LocalesScreen } from '../../Components/locales/locales-screen';
import { MenusScreen } from '../../Components/menus/menus-screen';
import { PagesScreen } from '../../Components/pages/pages-screen';
import type { Props } from '../../types';

// One Laravel page serves the prototype's four publishing views (cms, pages,
// menus, locales), selected by `?view=`. Each screen lives in its own folder.
export default function PublishingIndex(props: Props) {
    const [view] = useView(['pages', 'menus', 'locales'] as const, 'cms');

    return (
        <>
            <Head title={`Publishing · ${props.organization.name}`} />
            {view === 'pages' ? (
                <PagesScreen {...props} />
            ) : view === 'menus' ? (
                <MenusScreen {...props} />
            ) : view === 'locales' ? (
                <LocalesScreen {...props} />
            ) : (
                <CmsScreen {...props} />
            )}
        </>
    );
}

PublishingIndex.layout = {
    breadcrumbs: [{ title: 'Website CMS', href: '#' }],
};
