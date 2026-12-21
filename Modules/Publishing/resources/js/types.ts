// Inertia props shared by the publishing screens (PublishingController@index).
export type LocaleRow = {
    id: number;
    tag: string;
    direction: 'ltr' | 'rtl';
    currency: string;
    timezone: string;
    precision_digits: number;
    fallback_id: number | null;
};

export type SiteRow = {
    id: number;
    hostname: string;
    default_locale_id: number;
    name: string;
    locales: { locale_id: number; enabled: boolean }[];
};

export type VersionRow = {
    id: number;
    revision: number;
    title: string;
    description: string | null;
    status: string;
    published_at: string | null;
    blocks: {
        id: number;
        kind: string;
        settings: Record<string, unknown>;
        body: Record<string, unknown>;
    }[];
    questionnaires: {
        id: number;
        title: string;
        questions: {
            id: number;
            prompt: string;
            kind: string;
            required: boolean;
        }[];
    }[];
};

export type RouteRow = {
    id: number;
    site_id: number;
    locale_id: number;
    locale_tag: string;
    path: string;
    versions: VersionRow[];
};

export type PageRow = {
    id: number;
    site_id: number;
    parent_id: number | null;
    kind: string;
    internal_name: string;
    template: string;
    routes: RouteRow[];
};

export type MenuRow = {
    id: number;
    site_id: number;
    locale_id: number;
    locale_tag: string;
    placement: string;
    items: {
        id: number;
        parent_id: number | null;
        label: string;
        position: number;
        route_id: number | null;
        route_path: string | null;
        external_url: string | null;
    }[];
};

export type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    locales: LocaleRow[];
    sites: SiteRow[];
    pages: PageRow[];
    menus: MenuRow[];
    capabilities: { manage: boolean; publish: boolean };
};
