// Inertia props shared by the publishing screens (PublishingController@index).
export type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    view: 'cms' | 'pages' | 'menus' | 'locales';
    capabilities: { manage: boolean; publish: boolean };
};
