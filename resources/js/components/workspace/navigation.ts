import type { LucideIcon } from 'lucide-react';
import type { WorkspaceCrumb } from './navigation-context';

export type NavigationLink = { label: string; href: string; icon: LucideIcon };
export type NavEntry = NavigationLink & {
    key: string;
    badge?: number;
    exactOnly?: boolean;
    preserveWithinPage?: boolean;
    ownHeading?: boolean;
    heading?: string;
};
export type WorkspaceTone =
    | 'direction'
    | 'marketing'
    | 'sales'
    | 'delivery'
    | 'operations'
    | 'finance'
    | 'people'
    | 'publishing'
    | 'governance'
    | 'clients';
export type NavSection = {
    name: string;
    links: NavEntry[];
    landing?: NavEntry;
    icon?: LucideIcon;
    tone?: WorkspaceTone;
};

/** A shell receives a complete navigation model. No implicit staff links are appended. */
export type WorkspaceNavigation = {
    home: string;
    label: string;
    brand: string;
    role: string;
    search: string;
    sections: NavSection[];
    organizationSlug?: string;
    contextTrail?: WorkspaceCrumb[];
    searchItems?: { key: string; label: string; href: string; group: string }[];
    expanded?: string;
    preferenceKey: string;
    alert?: { href: string; label: string; title: string; active: boolean };
    profile?: NavigationLink[];
    tools?: NavigationLink[];
    switcher?: {
        label: string;
        value: string;
        options: { label: string; href: string; value: string }[];
    };
};
